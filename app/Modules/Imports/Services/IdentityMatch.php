<?php

namespace App\Modules\Imports\Services;

use App\Modules\Beneficiaries\Models\Beneficiary;
use Illuminate\Support\Facades\DB;

class IdentityMatch
{
    public function candidates(string $organization, array $data, ?string $ownBatch = null): array
    {
        $names = array_values(array_filter([$data['full_name'], $data['full_name_ar'], $data['full_name_en']]));
        $variants = array_values(array_unique(array_filter(array_merge($names, array_map(self::normalizeName(...), $names)))));
        if (!$variants) {
            return [];
        }

        $birth = $data['date_of_birth'];
        $phone = $data['phone'];
        $rows = Beneficiary::where('organization_id', $organization)->where('national_id', '!=', $data['national_id'])
            ->where(function ($query) use ($variants, $birth, $phone) {
                $query->whereIn('full_name', $variants)
                    ->orWhereIn(DB::raw(self::nameExpression('full_name')), $variants)
                    ->orWhereIn(DB::raw(self::nameExpression('full_name_ar')), $variants)
                    ->orWhereIn(DB::raw(self::nameExpression('full_name_en')), $variants);
                if ($birth !== '') {
                    $query->orWhere('date_of_birth', $birth);
                }
                if ($phone !== '') {
                    $query->orWhere('phone', $phone);
                }
            })->when($ownBatch, fn ($query) => $query->whereNotExists(fn ($imports) => $imports->selectRaw('1')
                ->from('import_rows')->where('import_batch_id', $ownBatch)->where('result', 'created')
                ->whereColumn('import_rows.national_id', 'beneficiaries.national_id')))
            ->orderBy('id')->limit(250)->get();
        $normalized = array_map(self::normalizeName(...), $names);
        $result = [];
        foreach ($rows as $candidate) {
            $otherNames = array_map(self::normalizeName(...), array_filter([$candidate->full_name, $candidate->full_name_ar, $candidate->full_name_en]));
            $nameScore = 0;
            foreach ($normalized as $name) {
                foreach ($otherNames as $other) {
                    $nameScore = max($nameScore, self::similarity($name, $other));
                }
            }
            if ($nameScore < 2) {
                continue;
            }
            $otherBirth = $candidate->date_of_birth?->format('Y-m-d') ?? '';
            $otherPhone = self::phone($candidate->phone ?? '');
            $sameBirth = $birth !== '' && $birth === $otherBirth;
            $samePhone = $otherPhone !== '' && self::phone($phone) === $otherPhone;
            $sameGender = $data['gender'] !== '' && $data['gender'] === $candidate->gender;
            $family = [];
            if (!empty($data['kinships'])) {
                $family = DB::table('beneficiary_kinships as k')->join('beneficiaries as b', 'k.relative_id', '=', 'b.id')
                    ->where('k.organization_id', $organization)->where('b.organization_id', $organization)
                    ->where('k.beneficiary_id', $candidate->id)->whereNull('b.deleted_at')->pluck('b.national_id','k.kind')->all();
            }
            $familyMatch = 0;
            $familyConflict = false;
            foreach ($data['kinships'] ?? [] as $kind => $id) {
                if (isset($family[$kind])) {
                    $familyMatch += (int) ($family[$kind] === $id);
                    $familyConflict = $familyConflict || $family[$kind] !== $id;
                }
            }
            $conflict = ($birth !== '' && $otherBirth !== '' && !$sameBirth) || $familyConflict
                || ($data['gender'] !== '' && $candidate->gender && !$sameGender);
            $strong = $sameBirth || $samePhone || $familyMatch > 0;
            $comparison = hash('sha256', json_encode([$otherNames,$otherBirth,$otherPhone,$candidate->gender,$family], JSON_THROW_ON_ERROR));
            $result[] = ['id'=>$candidate->id, 'comparison'=>$comparison, 'score'=>$nameScore + $sameBirth * 3 + $samePhone * 3 + $sameGender + $familyMatch * 3,
                'level'=>$strong && $conflict ? 'high' : ($strong ? 'possible' : 'name_only'),
                'name'=>$nameScore, 'birth'=>$sameBirth, 'phone'=>$samePhone, 'gender'=>$sameGender, 'family'=>$familyMatch,
                'birth_conflict'=>$birth !== '' && $otherBirth !== '' && !$sameBirth, 'family_conflict'=>$familyConflict,
                'gender_conflict'=>$data['gender'] !== '' && $candidate->gender && !$sameGender];
        }
        usort($result, static fn ($a,$b) => [$b['level'] !== 'name_only', $b['score']] <=> [$a['level'] !== 'name_only', $a['score']]);

        return array_slice($result, 0, 5);
    }

    public static function nameExpression(string $column): string
    {
        // Match the indexed database expression on both PostgreSQL and SQLite.
        return "lower(trim(replace(replace(replace(replace(replace(replace({$column},'أ','ا'),'إ','ا'),'آ','ا'),'ٱ','ا'),'ى','ي'),'ـ','')))";
    }

    private static function normalizeName(string $name): string
    {
        $name = strtr(mb_strtolower($name), ['أ'=>'ا','إ'=>'ا','آ'=>'ا','ٱ'=>'ا','ى'=>'ي','ـ'=>'']);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', preg_replace('/\p{M}/u', '', $name)));
    }

    private static function similarity(string $a, string $b): int
    {
        $left = explode(' ', $a);
        $right = explode(' ', $b);
        if (count($left) < 3 || count($right) < 3) {
            return 0;
        }
        if ($a === $b) {
            return 4;
        }
        $common = count(array_intersect(array_unique($left), array_unique($right)));

        return $common >= 3 && $common >= min(count($left), count($right)) ? 2 : 0;
    }

    private static function phone(string $phone): string
    {
        return preg_replace('/[^0-9]/', '', $phone);
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoData extends Command
{
    /** Fictional names, in order: H1 (5), H2 (3), H3 (4), H4 (2), H5 (6), H6 (3), then 2 singles = 25. */
    public const NAMES = [
        'أحمد سليمان النجار', 'فاطمة يوسف النجار', 'خالد أحمد النجار', 'سارة أحمد النجار', 'يوسف أحمد النجار',
        'محمود عبد الله حجازي', 'ليلى محمود حجازي', 'عمر محمود حجازي',
        'إبراهيم حسن أبو سعدة', 'مريم إبراهيم أبو سعدة', 'علي إبراهيم أبو سعدة', 'نور إبراهيم أبو سعدة',
        'سعيد ناصر الكحلوت', 'هدى سعيد الكحلوت',
        'ياسر موسى البنا', 'رنا ياسر البنا', 'آدم ياسر البنا', 'ملك ياسر البنا', 'زياد ياسر البنا', 'جنى ياسر البنا',
        'طارق فؤاد عبد ربه', 'دينا طارق عبد ربه', 'بسمة طارق عبد ربه',
        'منى كامل الأغا', 'جمال رشاد صيام',
    ];

    /** Old demo rows (created before the Gaza names) and their new names, used by ohon:demo-rename. */
    public const RENAME_AREAS = ['DEMO-GOV' => 'محافظة غزة', 'DEMO-CITY' => 'مدينة غزة', 'DEMO-NBH' => 'الرمال', 'DEMO-CAMP' => 'مخيم الشاطئ'];
    public const RENAME_CENTERS = ['DEMO-N' => 'مركز توزيع مدينة غزة', 'DEMO-S' => 'مركز توزيع مخيم الشاطئ'];

    protected $signature = 'ohon:demo {email : Email of an existing admin; the demo data goes into that user\'s organization} {--mark-organization : Explicitly label this organization as a demonstration environment}';

    protected $description = 'Add demo areas, centers, households and an ACTIVE campaign so /pos can be tried. Adds only; runs once per organization.';

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower($this->argument('email')))->first();
        $membership = $user ? Membership::where('user_id', $user->id)->where('is_active', true)->first() : null;
        if (! $membership) {
            $this->error('No user with a membership found for this email. Run ohon:setup first.');

            return self::FAILURE;
        }
        $orgId = $membership->organization_id;

        if (Campaign::withTrashed()->where('organization_id', $orgId)->where('code', 'DEMO')->exists()) {
            $this->error('Demo data already exists in this organization (campaign DEMO). Nothing changed.');

            return self::FAILURE;
        }

        $areas = new AreaService();
        $bens = new BeneficiaryService();
        $hh = new HouseholdService();
        $campaigns = new CampaignService();

        $summary = DB::transaction(function () use ($orgId, $user, $areas, $bens, $hh, $campaigns) {
            if ($this->option('mark-organization')) {
                \App\Modules\Core\Models\Organization::whereKey($orgId)->update(['is_demo' => true]);
            }
            // Fictional distribution points named after real places.
            $cGaza = Center::create(['organization_id' => $orgId, 'name' => 'مركز توزيع مدينة غزة', 'code' => 'DEMO-N']);
            $cShati = Center::create(['organization_id' => $orgId, 'name' => 'مركز توزيع مخيم الشاطئ', 'code' => 'DEMO-S']);
            $cNorth = Center::create(['organization_id' => $orgId, 'name' => 'مركز توزيع شمال غزة', 'code' => 'DEMO-C3']);
            $cMiddle = Center::create(['organization_id' => $orgId, 'name' => 'مركز توزيع دير البلح', 'code' => 'DEMO-C4']);
            $cKhan = Center::create(['organization_id' => $orgId, 'name' => 'مركز توزيع خان يونس', 'code' => 'DEMO-C5']);

            // Areas: governorate > city > neighborhood / camp
            $gazaGov = $areas->create($orgId, 'governorate', 'محافظة غزة', 'DEMO-GOV');
            $northGov = $areas->create($orgId, 'governorate', 'محافظة شمال غزة', 'DEMO-GOV-N');
            $middleGov = $areas->create($orgId, 'governorate', 'محافظة دير البلح', 'DEMO-GOV-M');
            $khanGov = $areas->create($orgId, 'governorate', 'محافظة خان يونس', 'DEMO-GOV-K');
            $rafahGov = $areas->create($orgId, 'governorate', 'محافظة رفح', 'DEMO-GOV-R');

            $gazaCity = $areas->create($orgId, 'city', 'مدينة غزة', 'DEMO-CITY', $gazaGov->id);
            $jabalia = $areas->create($orgId, 'city', 'جباليا', 'DEMO-JAB', $northGov->id);
            $beitLahia = $areas->create($orgId, 'city', 'بيت لاهيا', 'DEMO-BL', $northGov->id);
            $deir = $areas->create($orgId, 'city', 'دير البلح', 'DEMO-DB', $middleGov->id);
            $khan = $areas->create($orgId, 'city', 'خان يونس', 'DEMO-KY', $khanGov->id);
            $rafah = $areas->create($orgId, 'city', 'رفح', 'DEMO-RF', $rafahGov->id);

            $rimal = $areas->create($orgId, 'neighborhood', 'الرمال', 'DEMO-NBH', $gazaCity->id);
            $shujaiya = $areas->create($orgId, 'neighborhood', 'الشجاعية', 'DEMO-NBH-SHU', $gazaCity->id);
            $tuffah = $areas->create($orgId, 'neighborhood', 'التفاح', 'DEMO-NBH-TUF', $gazaCity->id);
            $zeitoun = $areas->create($orgId, 'neighborhood', 'الزيتون', 'DEMO-NBH-ZEI', $gazaCity->id);
            $areas->create($orgId, 'neighborhood', 'الشيخ رضوان', 'DEMO-NBH-SHR', $gazaCity->id);
            $nasr = $areas->create($orgId, 'neighborhood', 'النصر', 'DEMO-NBH-NAS', $gazaCity->id);
            $shatiCamp = $areas->create($orgId, 'camp', 'مخيم الشاطئ', 'DEMO-CAMP', $gazaGov->id);
            $jabaliaCamp = $areas->create($orgId, 'camp', 'مخيم جباليا', 'DEMO-CAMP-JAB', $northGov->id);

            $areas->create($orgId, 'city', 'بيت حانون', 'DEMO-BH', $northGov->id);
            $areas->create($orgId, 'city', 'الزهراء', 'DEMO-ZAHRA', $gazaGov->id);
            $areas->create($orgId, 'camp', 'مخيم النصيرات', 'DEMO-NUSEIRAT', $middleGov->id);
            $areas->create($orgId, 'camp', 'مخيم البريج', 'DEMO-BUREIJ', $middleGov->id);
            $areas->create($orgId, 'city', 'عبسان الجديدة', 'DEMO-ABASAN', $khanGov->id);

            // PCBS census localities and 2021 locality codes. Camps are separate localities in the census.
            $englishNames = [
                'DEMO-GOV' => 'Gaza Governorate', 'DEMO-GOV-N' => 'North Gaza Governorate',
                'DEMO-GOV-M' => 'Deir al-Balah Governorate', 'DEMO-GOV-K' => 'Khan Younis Governorate',
                'DEMO-GOV-R' => 'Rafah Governorate', 'DEMO-CITY' => 'Gaza City', 'DEMO-JAB' => 'Jabalia',
                'DEMO-BL' => 'Beit Lahia', 'DEMO-DB' => 'Deir al-Balah', 'DEMO-KY' => 'Khan Younis', 'DEMO-RF' => 'Rafah',
                'DEMO-NBH' => 'Al-Rimal', 'DEMO-NBH-SHU' => "Al-Shuja'iyya", 'DEMO-NBH-TUF' => 'Al-Tuffah',
                'DEMO-NBH-ZEI' => 'Al-Zaytoun', 'DEMO-NBH-SHR' => 'Sheikh Radwan', 'DEMO-NBH-NAS' => 'Al-Nasr',
                'DEMO-CAMP' => 'Al-Shati Camp', 'DEMO-CAMP-JAB' => 'Jabalia Camp', 'DEMO-BH' => 'Beit Hanoun',
                'DEMO-ZAHRA' => 'Al-Zahra', 'DEMO-NUSEIRAT' => 'Nuseirat Camp', 'DEMO-BUREIJ' => 'Al-Bureij Camp',
                'DEMO-ABASAN' => 'Abasan al-Jadida',
            ];
            foreach ($englishNames as $code => $label) {
                \App\Modules\Geo\Models\Area::where('organization_id', $orgId)->where('code', $code)->update(['name_en' => $label]);
            }
            $areas->mapCenter($northGov, $cNorth, true);
            $areas->mapCenter($middleGov, $cMiddle, true);
            $areas->mapCenter($khanGov, $cKhan, true);

            $areas->mapCenter($gazaCity, $cGaza, true);    // default for Gaza City and its neighborhoods
            $areas->mapCenter($shatiCamp, $cShati, true);
            $areas->mapCenter($jabalia, $cNorth, true);
            $areas->mapCenter($beitLahia, $cNorth, true);
            $areas->mapCenter($deir, $cMiddle, true);
            $areas->mapCenter($khan, $cKhan, true);
            $areas->mapCenter($rafah, $cKhan, true);       // Rafah is served from the Khan Younis center for now

            // Households: [code, area, member names (head first)]
            $names = self::NAMES;
            $families = [
                ['DEMO-H1', $rimal, array_splice($names, 0, 5)],
                ['DEMO-H2', $shujaiya, array_splice($names, 0, 3)],
                ['DEMO-H3', $tuffah, array_splice($names, 0, 4)],
                ['DEMO-H4', $zeitoun, array_splice($names, 0, 2)],
                ['DEMO-H5', $jabaliaCamp, array_splice($names, 0, 6)],
                ['DEMO-H6', $khan, array_splice($names, 0, 3)],
            ];
            $singles = [[$names[0], $nasr], [$names[1], $deir]];
            $n = 0;
            $ids = [];
            foreach ($families as [$code, $area, $members]) {
                $h = $hh->create($orgId, $code);
                $hh->changeAddress($h, $area, 'عنوان تجريبي '.$code, $user);
                foreach ($members as $i => $name) {
                    $nid = sprintf('DEMO-%06d', ++$n);
                    $b = $bens->create($orgId, ['full_name' => $name, 'national_id' => $nid, 'phone' => sprintf('DEMO-TEL-%06d', $n)], $user);
                    $hh->addMember($h, $b, $i === 0, $i === 0 ? 'head' : null, $user);
                    $ids[] = [$nid, $name, $code, $i === 0];
                }
            }
            // Two beneficiaries without a household (own address)
            foreach ($singles as [$name, $area]) {
                $nid = sprintf('DEMO-%06d', ++$n);
                $b = $bens->create($orgId, ['full_name' => $name, 'national_id' => $nid], $user);
                $hh->setOverride($b, $area, 'عنوان تجريبي');
                $ids[] = [$nid, $name, '-', false];
            }

            // Campaign: household food parcel (10 + 2 per member) and individual bread (3 each)
            $food = $campaigns->createAidType($orgId, 'سلة غذائية (تجريبي)', 'DEMO-FOOD', 'سلة');
            $bread = $campaigns->createAidType($orgId, 'خبز (تجريبي)', 'DEMO-BREAD', 'ربطة');
            $c = $campaigns->create($orgId, 'حملة تجريبية', 'DEMO');
            $campaigns->setAidItem($c, $food, 'household', 10, 2);
            $campaigns->setAidItem($c, $bread, 'individual', 3, 0);
            $campaigns->transition($c, 'preparing', $user);
            (new EntitlementService())->generate($c->fresh());
            $assign = (new AssignmentService())->generate($c->fresh());
            $campaigns->transition($c->fresh(), 'approved', $user);
            $campaigns->transition($c->fresh(), 'active', $user);

            return ['ids' => $ids, 'assign' => $assign];
        });

        $this->info('Demo data added. Active campaign: "حملة تجريبية". Open /pos, choose the campaign and a center.');
        $this->line("Assigned entitlements: {$summary['assign']['assigned']} (unassigned: ".count($summary['assign']['unassigned']).')');
        $this->line('Gaza City center: H1-H4 and the single in Nasr. North Gaza center: H5 (Jabalia camp). Khan Younis center: H6. Deir al-Balah center: the second single.');
        $this->line('Try these national IDs (head of each household first):');
        foreach ($summary['ids'] as [$nid, $name, $code, $head]) {
            $this->line("  {$nid}  {$name}  {$code}".($head ? '  (head)' : ''));
        }

        return self::SUCCESS;
    }
}

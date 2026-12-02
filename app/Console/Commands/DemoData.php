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
    protected $signature = 'ohon:demo {email : Email of an existing admin; the demo data goes into that user\'s organization}';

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
            // Centers
            $north = Center::create(['organization_id' => $orgId, 'name' => 'مركز الشمال (تجريبي)', 'code' => 'DEMO-N']);
            $south = Center::create(['organization_id' => $orgId, 'name' => 'مركز الجنوب (تجريبي)', 'code' => 'DEMO-S']);

            // Areas: governorate > city > neighborhood / camp
            $gov = $areas->create($orgId, 'governorate', 'محافظة تجريبية', 'DEMO-GOV');
            $city = $areas->create($orgId, 'city', 'مدينة تجريبية', 'DEMO-CITY', $gov->id);
            $nbh = $areas->create($orgId, 'neighborhood', 'حي الشمال', 'DEMO-NBH', $city->id);
            $camp = $areas->create($orgId, 'camp', 'مخيم الجنوب', 'DEMO-CAMP', $city->id);
            $areas->mapCenter($city, $north, true);   // default for the whole city
            $areas->mapCenter($camp, $south, true);   // the camp uses the south center

            // Households: [code, area, head name, other members]
            $families = [
                ['DEMO-H1', $nbh, 'أحمد', ['فاطمة', 'خالد', 'سارة', 'يوسف']],
                ['DEMO-H2', $nbh, 'محمود', ['ليلى', 'عمر']],
                ['DEMO-H3', $nbh, 'إبراهيم', ['مريم', 'علي', 'نور']],
                ['DEMO-H4', $nbh, 'سعيد', ['هدى']],
                ['DEMO-H5', $camp, 'ياسر', ['رنا', 'آدم', 'ملك', 'زياد', 'جنى']],
                ['DEMO-H6', $camp, 'طارق', ['دينا', 'بسمة']],
            ];
            $n = 0;
            $ids = [];
            foreach ($families as [$code, $area, $headName, $others]) {
                $h = $hh->create($orgId, $code);
                $hh->changeAddress($h, $area, 'عنوان تجريبي '.$code, $user);
                foreach (array_merge([$headName], $others) as $i => $name) {
                    $nid = (string) (99000000 + (++$n));
                    $b = $bens->create($orgId, ['full_name' => $name.' (تجريبي)', 'national_id' => $nid, 'phone' => '0590000'.$n], $user);
                    $hh->addMember($h, $b, $i === 0, $i === 0 ? 'head' : null, $user);
                    $ids[] = [$nid, $name, $code, $i === 0];
                }
            }
            // Two beneficiaries without a household (own address)
            foreach (['منى', 'جمال'] as $name) {
                $nid = (string) (99000000 + (++$n));
                $b = $bens->create($orgId, ['full_name' => $name.' (تجريبي)', 'national_id' => $nid], $user);
                $hh->setOverride($b, $nbh, 'عنوان تجريبي');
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

            return ['ids' => $ids, 'assign' => $assign, 'north' => $north, 'south' => $south];
        });

        $this->info('Demo data added. Active campaign: "حملة تجريبية". Open /pos, choose the campaign and a center.');
        $this->line("Assigned entitlements: {$summary['assign']['assigned']} (unassigned: ".count($summary['assign']['unassigned']).')');
        $this->line('North center: households DEMO-H1..H4 and the 2 single beneficiaries. South center: DEMO-H5, DEMO-H6.');
        $this->line('Try these national IDs (head of each household first):');
        foreach ($summary['ids'] as [$nid, $name, $code, $head]) {
            $this->line("  {$nid}  {$name}  {$code}".($head ? '  (head)' : ''));
        }

        return self::SUCCESS;
    }
}

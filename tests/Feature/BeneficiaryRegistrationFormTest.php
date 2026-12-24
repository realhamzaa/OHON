<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BeneficiaryRegistrationFormTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private string $form;
    private string $area;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org = Organization::create(['name'=>'Registration fixture','slug'=>'registration']);
        $this->admin = User::factory()->create();
        Membership::create(['organization_id'=>$this->org->id,'user_id'=>$this->admin->id,
            'role_id'=>RoleTemplates::ensure($this->org->id,'admin')->id]);
        $this->area = app(AreaService::class)->create($this->org->id,'city','Fixture city','TEST-CITY')->id;
        $this->actingAs($this->admin)->get('/admin/forms/edit')->assertOk()->assertSee('نوع النموذج')->assertSee('تسجيل بيانات');
        $this->get('/admin/forms/edit?kind=beneficiary_registration')->assertOk()->assertSee('حفظ مسودة');
        $this->post('/admin/forms/edit',['kind'=>'beneficiary_registration','title'=>'تسجيل بيانات الاختبار',
            'title_en'=>'Fixture registration'])->assertRedirect();
        $this->form = DB::table('collection_forms')->sole()->id;
        $this->get('/admin/forms/'.$this->form.'/preview')->assertOk()->assertSee('الاسم الرباعي بالعربية');
        $this->get('/forms/'.$this->form)->assertNotFound();
        $this->get('/admin/forms/edit/'.$this->form)->assertOk()->assertDontSee('data-form-share',false)->assertSee('نشر');
        $this->post('/admin/forms/'.$this->form.'/transition',['status'=>'published'])->assertRedirect();
        $this->get('/admin/forms/edit/'.$this->form)->assertOk()->assertSee('رابط تعبئة النموذج')
            ->assertSee('/forms/'.$this->form)->assertSee('هذا رابط تجربة على الجهاز الحالي');
        Auth::forgetGuards();
    }

    private function path(string $step): string
    {
        return '/forms/'.$this->form.'/registration/'.$step;
    }

    private function person(): Beneficiary
    {
        return app(BeneficiaryService::class)->create($this->org->id, [
            'national_id'=>'000040501','full_name_en'=>'Protected Original Name','date_of_birth'=>'1990-03-18','phone'=>'0591234567',
        ]);
    }

    private function begin(string $identity): void
    {
        $this->post($this->path('start'),['national_id'=>$identity])->assertRedirect($this->path('challenge'));
    }

    private function preview(string $step, array $profile): string
    {
        $preview = $this->post($this->path($step),$profile)->assertOk()->assertSee('تأكيد وإرسال للمراجعة');
        preg_match('/name="review_token" value="([^"]+)"/',$preview->getContent(),$tokens);

        return $tokens[1];
    }

    private function confirm(string $step, string $token): void
    {
        $this->post($this->path($step),['submit_proposal'=>'1','review_token'=>$token])->assertRedirect('/forms/'.$this->form);
    }

    public function test_new_registration_requires_confirmation_and_an_authorized_decision(): void
    {
        $this->get('/forms/'.$this->form)->assertOk()->assertSee('رقم الهوية')->assertSee('متابعة')->assertDontSee('name="next"',false);
        $this->post($this->path('start'),['national_id'=>'000040502','next'=>'challenge'])
            ->assertRedirect($this->path('application'));
        $this->get($this->path('application'))->assertOk()->assertSee('Fixture city')->assertSee('000040502')
            ->assertSee('name="date_of_birth"',false)->assertDontSee('data-date-target="date_of_birth"',false);
        $token = $this->preview('application',['full_name_ar'=>'اسم تجربة تسجيل جديد','full_name_en'=>'New Fixture Name',
            'geo_path'=>[$this->area],'marital_status'=>'married','household_size'=>3,'spouse_national_id'=>'000040503']);
        $this->assertDatabaseCount('portal_requests',0);
        $this->post($this->path('application'),['submit_proposal'=>'1','review_token'=>'forged'])->assertForbidden();
        $this->get($this->path('application'))->assertOk()->assertSee('000040502');
        $this->post($this->path('application'),['submit_proposal'=>'1','review_token'=>$token,'national_id'=>'000099999'])
            ->assertRedirect('/forms/'.$this->form);
        $this->confirm('application',$token);
        $this->assertDatabaseCount('portal_requests',1);
        $pending = DB::table('portal_requests')->sole();
        $this->assertSame('pending',$pending->status);
        $this->assertSame('000040502',$pending->national_id);
        $this->assertDatabaseMissing('beneficiaries',['national_id'=>'000040502']);
        $this->get('/admin/portal-requests/'.$pending->id)->assertRedirect('/login');

        $viewer=User::factory()->create();
        Membership::create(['organization_id'=>$this->org->id,'user_id'=>$viewer->id,
            'role_id'=>RoleTemplates::ensure($this->org->id,'distribution_clerk')->id]);
        $this->actingAs($viewer)->get('/admin/portal-requests/'.$pending->id)->assertForbidden();
        $this->post('/admin/portal-requests/'.$pending->id.'/approve')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/portal-requests?q=000040502')->assertOk()->assertSee('000040502');
        $this->post('/admin/portal-requests/'.$pending->id.'/approve',['reason'=>'Verified manually'])->assertRedirect();
        $this->assertDatabaseHas('beneficiaries',['national_id'=>'000040502','full_name_en'=>'New Fixture Name','override_area_id'=>$this->area]);
        $this->assertDatabaseHas('portal_requests',['id'=>$pending->id,'status'=>'approved','reviewed_by'=>$this->admin->id,'review_note'=>'Verified manually']);
        $this->assertDatabaseMissing('beneficiaries',['national_id'=>'000040503']);
    }

    public function test_existing_profile_requires_two_factors_and_changes_only_on_approval(): void
    {
        $person = $this->person();
        $this->get($this->path('update'))->assertRedirect('/forms/'.$this->form);
        $this->post($this->path('start'),['national_id'=>' 000 040501 ','next'=>'application'])->assertRedirect($this->path('challenge'));
        $this->get($this->path('challenge'))->assertOk()->assertSee($person->national_id)->assertDontSee('Protected Original Name');
        $this->get($this->path('application'))->assertRedirect($this->path('challenge'));
        $this->post($this->path('application'),['full_name_en'=>'Forged'])->assertRedirect($this->path('challenge'));
        $this->post($this->path('update'),['full_name_en'=>'Forged'])->assertRedirect($this->path('challenge'));
        $this->assertDatabaseCount('portal_requests',0);
        $this->post($this->path('challenge'),['birth'=>'1990-03-19','phone'=>'0591234567'])
            ->assertOk()->assertDontSee('Protected Original Name')->assertSessionMissing('_old_input.phone');
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591234567'])->assertRedirect($this->path('update'));
        $this->get($this->path('update'))->assertOk()->assertSee('Protected Original Name')->assertSee($person->national_id)
            ->assertDontSee('name="national_id"',false)->assertHeader('Referrer-Policy','no-referrer');
        $this->get($this->path('application'))->assertRedirect($this->path('update'));
        $token = $this->preview('update',['full_name_en'=>'Proposed Fixture Name','phone'=>'0591234567','national_id'=>'000099999']);
        $this->post($this->path('update'),['submit_proposal'=>'1','review_token'=>$token,'national_id'=>'000099999'])
            ->assertRedirect('/forms/'.$this->form);
        $this->get($this->path('update'))->assertRedirect('/forms/'.$this->form);
        $pending = DB::table('portal_requests')->sole();
        $this->assertNotNull($pending->verified_at);
        $this->assertSame('update',$pending->type);
        $this->assertSame($person->national_id,$pending->national_id);
        $this->assertSame($person->id,$pending->beneficiary_id);
        $this->assertSame('Protected Original Name',$person->fresh()->full_name_en);

        $this->actingAs($this->admin)->get('/admin/portal-requests/'.$pending->id)->assertOk()
            ->assertSee('Protected Original Name')->assertSee('Proposed Fixture Name');
        $this->post('/admin/portal-requests/'.$pending->id.'/approve')->assertRedirect();
        $this->assertSame('Proposed Fixture Name',$person->fresh()->full_name_en);
        $this->assertSame('000040501',$person->fresh()->national_id);
        $this->assertDatabaseCount('beneficiaries',1);
        $this->assertSame('Protected Original Name',$person->histories()->sole()->old_values['full_name_en']);
    }

    public function test_failures_are_neutral_and_attempt_limits_and_expiry_are_enforced(): void
    {
        $person = $this->person();
        $this->begin($person->national_id);
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591000000'])
            ->assertOk()->assertSee('تعذّر التحقق')->assertDontSee('Protected Original Name');
        for ($i=0;$i<4;$i++) {
            $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591000000'])->assertOk();
        }
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591234567'])
            ->assertOk()->assertSee('تعذّر التحقق')->assertDontSee('Protected Original Name');
        $this->travel(16)->minutes();
        $this->get($this->path('application'))->assertRedirect('/forms/'.$this->form);
        $this->begin($person->national_id);
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591234567'])->assertRedirect($this->path('update'));
        $this->travel(11)->minutes();
        $this->get($this->path('update'))->assertRedirect('/forms/'.$this->form);
    }

    public function test_generic_forms_cannot_bypass_registration_and_manual_requests_cannot_overwrite(): void
    {
        $this->post('/forms/'.$this->form,['revision'=>1])->assertNotFound();
        $this->post($this->path('start'),['national_id'=>'000040501'])->assertRedirect($this->path('application'));
        $token = $this->preview('application',['full_name_en'=>'Manual claimant']);
        $this->confirm('application',$token);
        $person = $this->person();
        $pending = DB::table('portal_requests')->sole();
        $this->actingAs($this->admin)->post('/admin/portal-requests/'.$pending->id.'/approve')->assertSessionHasErrors('request');
        $this->assertSame('Protected Original Name',$person->fresh()->full_name_en);
        $this->post('/admin/portal-requests/'.$pending->id.'/reject',['reason'=>'Use verified update'])->assertRedirect();
        $this->assertDatabaseHas('portal_requests',['id'=>$pending->id,'status'=>'rejected','review_note'=>'Use verified update']);
    }

    public function test_manual_review_requires_an_explicit_authorized_identity_attestation(): void
    {
        $this->post($this->path('start'),['national_id'=>'000040501'])->assertRedirect($this->path('application'));
        $this->confirm('application',$this->preview('application',['full_name_en'=>'Verified at the office']));
        $person = $this->person();
        $request = DB::table('portal_requests')->sole();
        $this->actingAs($this->admin)->post('/admin/portal-requests/'.$request->id.'/approve',['manual_review'=>1])
            ->assertSessionHasErrors('reason');
        $this->assertSame('Protected Original Name',$person->fresh()->full_name_en);
        $this->post('/admin/portal-requests/'.$request->id.'/approve',['manual_review'=>1,'reason'=>'In-person ID review'])->assertRedirect();
        $this->assertSame('Verified at the office',$person->fresh()->full_name_en);
        $this->assertDatabaseHas('portal_requests',['id'=>$request->id,'type'=>'update','status'=>'approved']);
        $this->assertDatabaseHas('audit_logs',['action'=>'portal.manual_identity_verified','subject_id'=>$request->id]);
    }

    public function test_a_registration_draft_switches_to_verification_if_the_identity_is_registered_before_confirmation(): void
    {
        $this->post($this->path('start'),['national_id'=>'000040501'])->assertRedirect($this->path('application'));
        $token = $this->preview('application',['full_name_en'=>'Draft registration']);
        $person = $this->person();
        $this->post($this->path('application'),['submit_proposal'=>'1','review_token'=>$token])
            ->assertRedirect($this->path('challenge'));
        $this->assertDatabaseCount('portal_requests',0);

        $person->delete();
        $this->begin('000040501');
        $this->get($this->path('application'))->assertRedirect($this->path('challenge'));
    }

    public function test_published_registration_has_printable_qr_templates_for_authorized_staff(): void
    {
        $path = '/admin/forms/'.$this->form.'/print';
        $this->get($path)->assertRedirect('/login');
        $this->actingAs($this->admin)->get('/admin/forms/edit/'.$this->form)->assertSee($path);
        $response = $this->get($path.'?template=cards&lang=en')->assertOk()
            ->assertSee('Two cards on A4')->assertSee('This link works only on this device.');
        $publicUrl = route('forms.fill', ['id'=>$this->form, 'lang'=>'en']);
        $response->assertSee($publicUrl);
        $html = new \DOMDocument();
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $images = (new \DOMXPath($html))->query('//img[@class="form-print-code"]');
        $this->assertCount(2, $images);
        $image = 'data:image/svg+xml;base64,'.base64_encode(\App\Support\QrCode::svg($publicUrl));
        foreach ($images as $element) {
            $this->assertSame($image, $element->getAttribute('src'));
        }
        $this->get($path.'?template=mono')->assertOk()->assertSee('form-print-sheet--mono', false);
        $this->post('/admin/forms/'.$this->form.'/transition', ['status'=>'paused'])->assertRedirect();
        $this->get($path)->assertNotFound();
    }

    public function test_public_registration_has_no_site_navigation_even_for_signed_in_visitors(): void
    {
        $url = '/forms/'.$this->form;
        $this->get($url)->assertOk()->assertDontSee('guest-toolbar', false)
            ->assertDontSee('language-picker', false)->assertDontSee('ohon-brand', false);

        $this->actingAs($this->admin)->get($url.'?lang=en')->assertOk()->assertSee('Continue')
            ->assertDontSee('language-picker', false)->assertDontSee('class="workspace"', false);
        $this->post($this->path('start'), ['national_id'=>'000040519'])->assertRedirect($this->path('application'));
        $this->get($this->path('application'))->assertOk()->assertDontSee('ohon-brand', false);
        $this->post($this->path('application'), ['full_name_en'=>'Standalone fixture'])
            ->assertOk()->assertSee($this->path('application'))->assertDontSee('language-picker', false)
            ->assertDontSee('ohon-brand', false);
    }

    public function test_registration_from_another_device_requires_secure_transport(): void
    {
        $this->withServerVariables(['REMOTE_ADDR'=>'192.168.20.10'])->get('/forms/'.$this->form)->assertForbidden();
        $this->get('https://localhost/forms/'.$this->form)->assertOk()->assertSee('رقم الهوية');
    }

    public function test_approval_blocks_an_update_if_the_official_profile_changed(): void
    {
        $person = $this->person();
        $this->begin($person->national_id);
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591234567'])->assertRedirect();
        $this->confirm('update',$this->preview('update',['full_name_en'=>'Stale proposal']));
        $pending = DB::table('portal_requests')->sole();
        app(BeneficiaryService::class)->update($person,['full_name_en'=>'Later staff edit'],$this->admin);
        $this->actingAs($this->admin)->post('/admin/portal-requests/'.$pending->id.'/approve')->assertSessionHasErrors('request');
        $this->assertSame('Later staff edit',$person->fresh()->full_name_en);
        $this->assertDatabaseHas('portal_requests',['id'=>$pending->id,'status'=>'pending']);
    }

    public function test_registration_customization_controls_visible_fields_and_preserves_submitted_answers(): void
    {
        $person = $this->person();
        $person->update(['override_area_id'=>$this->area, 'override_address_line'=>'Original address']);
        $editor = '/admin/forms/edit/'.$this->form;
        $transition = '/admin/forms/'.$this->form.'/transition';
        $settings = [
            'revision'=>1, 'hidden'=>['full_name_ar', 'phone', 'area_id', 'children'],
            'fields'=>[['label'=>'طريقة التواصل','label_en'=>'Contact preference','type'=>'select','required'=>1,
                'options'=>"رسالة | Message\nاتصال | Call"]],
        ];

        $this->actingAs($this->admin)->post($editor,$settings)->assertConflict();
        $this->post($transition,['status'=>'paused'])->assertRedirect();
        $this->get($editor)->assertOk()->assertSee('تخصيص النموذج')->assertSee('إضافة سؤال');
        $this->post($editor,['revision'=>1,'hidden'=>['full_name_ar','full_name_en']])->assertSessionHasErrors('hidden');
        $this->post($editor,['revision'=>1,'hidden'=>['national_id']])->assertSessionHasErrors('hidden.0');
        $this->post($editor,$settings)->assertRedirect($editor);
        $this->post($editor,$settings)->assertConflict();
        $this->get('/admin/forms/'.$this->form.'/preview')->assertOk()->assertSee('طريقة التواصل')
            ->assertSee('name="national_id"',false)->assertDontSee('name="phone"',false);
        $this->post($transition,['status'=>'published'])->assertRedirect();
        Auth::forgetGuards();

        $this->begin($person->national_id);
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591234567'])->assertRedirect($this->path('update'));
        $this->get($this->path('update'))->assertOk()->assertSee($person->national_id)
            ->assertSee('طريقة التواصل')->assertDontSee('name="full_name_ar"',false)
            ->assertDontSee('name="phone"',false)->assertDontSee('name="geo_path[]"',false)
            ->assertSee('name="address_line"',false)->assertDontSee('data-registration-children',false);
        $this->post($this->path('update'),['full_name_en'=>'Updated fixture'])->assertSessionHasErrors('answers.q1');
        $this->post($this->path('update'),['answers'=>['q1'=>'invalid']])->assertSessionHasErrors('answers.q1');
        $token = $this->preview('update',[
            'full_name_en'=>'Updated fixture','full_name_ar'=>'Hidden name','phone'=>'0591111111',
            'geo_path'=>['invalid'], 'address_line'=>'Updated address','answers'=>['q1'=>'0','unknown'=>'ignored'],
            'children'=>[['national_id'=>'forged']],
        ]);
        $this->get($this->path('update'))->assertOk()->assertSee('value="0" selected',false);
        $this->confirm('update',$token);
        $request = DB::table('portal_requests')->sole();
        $proposal = json_decode($request->registration_data,true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(['q1'=>'0'],$proposal['answers']);
        foreach (['full_name_ar','phone','area_id','children'] as $hidden) {
            $this->assertArrayNotHasKey($hidden,$proposal);
        }

        $this->actingAs($this->admin)->post($transition,['status'=>'paused'])->assertRedirect();
        $this->post($editor,['revision'=>2])->assertRedirect($editor);
        $this->get('/admin/forms/'.$this->form.'/preview')->assertOk()->assertDontSee('طريقة التواصل')->assertSee('name="phone"',false);
        $this->get('/admin/portal-requests/'.$request->id)->assertOk()->assertSee('طريقة التواصل')->assertSee('رسالة');
        $this->post('/admin/portal-requests/'.$request->id.'/approve')->assertRedirect();
        $this->assertDatabaseHas('portal_requests',['id'=>$request->id,'status'=>'approved']);
        $this->assertDatabaseHas('beneficiaries',['id'=>$person->id,'phone'=>'0591234567','full_name_en'=>'Updated fixture',
            'full_name_ar'=>null,'override_area_id'=>$this->area,'override_address_line'=>'Updated address']);
    }

    public function test_registration_adds_children_as_household_members_only_after_approval(): void
    {
        $this->post($this->path('start'),['national_id'=>'000041001'])->assertRedirect($this->path('application'));
        $this->get($this->path('application'))->assertOk()->assertSee('إضافة ابن أو ابنة');
        $son = ['national_id'=>'000 041002','name_en'=>'Sample son','relationship'=>'son','date_of_birth'=>'2016-02-10'];
        $daughter = ['national_id'=>'000041003','name_ar'=>'ابنة تجريبية','relationship'=>'daughter'];
        $this->post($this->path('application'),[
            'full_name_en'=>'Sample parent',
            'children'=>[$son, array_replace($daughter,['national_id'=>'000041002']), array_replace($daughter,['national_id'=>'000041001'])],
        ])->assertSessionHasErrors(['children.1.national_id','children.2.national_id']);
        $this->assertDatabaseCount('household_residents',0);

        $token = $this->preview('application',['full_name_en'=>'Sample parent','children'=>[$son,$daughter]]);
        $this->get($this->path('application'))->assertOk()->assertSee('Sample son')->assertSee('000041002');
        $this->confirm('application',$token);
        $request = DB::table('portal_requests')->sole();
        $this->assertDatabaseCount('household_residents',0);
        $this->actingAs($this->admin)->get('/admin/portal-requests/'.$request->id)->assertOk()
            ->assertSee('الأبناء المطلوب إضافتهم')->assertSee('Sample son')->assertSee('ابنة تجريبية');
        $this->post('/admin/portal-requests/'.$request->id.'/approve')->assertRedirect()->assertSessionHasNoErrors();
        $parent = Beneficiary::sole();
        $household = $parent->currentMembership()->sole()->household_id;
        $this->assertDatabaseHas('household_residents',['household_id'=>$household,'national_id'=>'000041002',
            'relationship'=>'son','name_en'=>'Sample son','gender'=>'male']);
        $this->assertSame('2016-02-10', \App\Modules\Beneficiaries\Models\HouseholdResident::where('national_id','000041002')->sole()->date_of_birth->toDateString());
        $this->assertDatabaseHas('household_residents',['household_id'=>$household,'national_id'=>'000041003',
            'relationship'=>'daughter','name_ar'=>'ابنة تجريبية','gender'=>'female']);
        $this->post('/admin/portal-requests/'.$request->id.'/approve')->assertSessionHasErrors('request');
        $this->assertDatabaseCount('household_residents',2);
    }

    public function test_child_conflict_rolls_back_verified_update_without_moving_any_member(): void
    {
        $person = $this->person();
        $other = app(BeneficiaryService::class)->create($this->org->id,['national_id'=>'000041004','full_name_en'=>'Other beneficiary']);
        $families = app(\App\Modules\Beneficiaries\Services\HouseholdService::class);
        $family = $families->forBeneficiary($person,$this->admin);
        $elsewhere = $families->forBeneficiary($other,$this->admin);
        app(\App\Modules\Beneficiaries\Services\HouseholdIntake::class)->add($elsewhere,[
            'national_id'=>'000041005','name'=>'Already lives elsewhere','relationship'=>'daughter',
        ],$this->admin);

        $this->begin($person->national_id);
        $this->post($this->path('challenge'),['birth'=>'1990-03-18','phone'=>'0591234567'])->assertRedirect();
        $token = $this->preview('update',['full_name_en'=>'Proposed name','children'=>[
            ['national_id'=>'000041006','name_en'=>'Proposed new son','relationship'=>'son'],
            ['national_id'=>'000041005','name_en'=>'Already lives elsewhere','relationship'=>'daughter'],
            ['national_id'=>'000041004','name_en'=>'Other beneficiary','relationship'=>'son'],
        ]]);
        $this->confirm('update',$token);
        $request = DB::table('portal_requests')->sole();
        $approve = '/admin/portal-requests/'.$request->id.'/approve';
        $this->actingAs($this->admin)->post($approve)->assertSessionHasErrors('children.2');
        $this->assertSame('Protected Original Name',$person->fresh()->full_name_en);
        $this->assertDatabaseMissing('household_residents',['household_id'=>$family->id,'national_id'=>'000041006']);
        $this->assertDatabaseHas('household_residents',['household_id'=>$elsewhere->id,'national_id'=>'000041005','left_at'=>null]);
        $this->assertDatabaseHas('portal_requests',['id'=>$request->id,'status'=>'pending']);

        // Once the household conflict is resolved, the independent beneficiary still blocks approval.
        app(\App\Modules\Beneficiaries\Services\HouseholdIntake::class)
            ->remove($elsewhere,$elsewhere->currentResidents()->sole()->id,$this->admin);
        $this->post($approve)->assertSessionHasErrors('children.3');
        $this->assertSame($elsewhere->id,$other->currentMembership()->sole()->household_id);
        $this->assertDatabaseMissing('household_residents',['household_id'=>$family->id,'national_id'=>'000041006']);
    }

    public function test_shared_intake_policy_overrides_hidden_required_fields_and_checks_children(): void
    {
        $transition = '/admin/forms/'.$this->form.'/transition';
        $this->actingAs($this->admin)->post($transition,['status'=>'paused'])->assertRedirect();
        $this->post('/admin/forms/edit/'.$this->form,['revision'=>1,'hidden'=>['date_of_birth']])->assertRedirect();
        $this->put('/admin/data-requirements',['required'=>['date_of_birth']])->assertRedirect();
        $this->post($transition,['status'=>'published'])->assertRedirect();
        Auth::forgetGuards();
        $this->post($this->path('start'),['national_id'=>'000040510'])->assertRedirect($this->path('application'));
        $this->get($this->path('application'))->assertOk()->assertSee('name="date_of_birth"',false);
        $this->post($this->path('application'),[
            'full_name_en'=>'Fixture parent','children'=>[['name_en'=>'Fixture child','national_id'=>'000040511','relationship'=>'daughter']],
        ])->assertSessionHasErrors('date_of_birth');
        $this->post($this->path('application'),[
            'full_name_en'=>'Fixture parent','date_of_birth'=>'1990-03-18',
            'children'=>[['name_en'=>'Fixture child','national_id'=>'000040511','relationship'=>'daughter']],
        ])->assertSessionHasErrors('children.0.date_of_birth');
    }
}

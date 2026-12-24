<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use App\Modules\Core\Services\CanonicalOrganization;
use App\Modules\Forms\BeneficiaryRegistration;
use App\Modules\Geo\Services\AddressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BeneficiaryRegistrationController extends Controller
{
    private const LIFETIME = 600;

    public function __construct(private BeneficiaryRegistration $registration, private AddressService $address) {}

    public function show(Request $request, string $id, string $step)
    {
        $form = $this->form($request,$id);
        $state = $this->state($request,$form);
        if (!$state) {
            return redirect()->route('forms.fill',$id);
        }
        $next = $this->stepFor($form, $state);
        if ($step !== $next) {
            return redirect()->route('forms.registration.show', [$id, $next]);
        }
        $person = $step === 'update' ? $this->verifiedPerson($form,$state) : null;
        if ($step === 'update' && !$person) {
            return redirect()->route('forms.fill',$id);
        }

        $draft = $state['review'] ?? null;

        return $this->page($form,$step,$person,
            draft: $draft && $draft['step'] === $step ? $draft['proposal'] : [], identity: $state['identity']);
    }

    public function store(Request $request, string $id, string $step)
    {
        $form = $this->form($request,$id);
        $key = $this->sessionKey($id);
        if ($step === 'start') {
            $data = $request->validate(['national_id'=>'required|string|max:30']);
            $identity = BeneficiaryService::normalizeNationalId($data['national_id']);
            if (!preg_match(IntakePolicy::IDENTITY_REGEX, $identity)) {
                throw ValidationException::withMessages(['national_id' => __(IntakePolicy::IDENTITY_MESSAGE)]);
            }
            $state = [
                'identity'=>$identity,
                'expires'=>now()->timestamp + self::LIFETIME, 'revision'=>(int) $form->revision, 'nonce'=>bin2hex(random_bytes(32)),
            ];
            $request->session()->put($key, $state);

            return redirect()->route('forms.registration.show', [$id, $this->stepFor($form, $state)]);
        }
        $state = $this->state($request,$form);
        if (!$state) {
            return redirect()->route('forms.fill',$id);
        }
        $next = $this->stepFor($form, $state);
        if ($step !== $next) {
            return redirect()->route('forms.registration.show', [$id, $next]);
        }
        if ($step === 'challenge') {
            return $this->challenge($request,$form,$state);
        }

        $person = $step === 'update' ? $this->verifiedPerson($form,$state) : null;
        if ($step === 'update' && !$person) {
            return redirect()->route('forms.fill',$id);
        }
        if (!$request->boolean('submit_proposal')) {
            $proposal = $this->registration->proposal($form,$state['identity'],$request->all(),$person);
            $token = bin2hex(random_bytes(24));
            $request->session()->put($key.'.review', ['token'=>$token,'proposal'=>$proposal,'step'=>$step]);

            return response()->view('forms.registration-confirm',[
                'form'=>$form,'step'=>$step,'token'=>$token,'proposal'=>$proposal,'identity'=>$state['identity'],
                'previous'=>$person ? $this->registration->snapshot($person) : [],
            ], headers: ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer']);
        }
        $review = $state['review'] ?? null;
        $token = $request->input('review_token');
        abort_unless($review && is_string($token) && $review['step'] === $step && hash_equals($review['token'],$token),403);
        $proposal = $review['proposal'];
        if (!Cache::add('registration-used:'.$state['nonce'], true, self::LIFETIME)) {
            $request->session()->forget($key);

            return redirect()->route('forms.fill',$id);
        }
        try {
            $this->registration->request($form,$state['identity'],$proposal,$person,$person ? $state['fingerprint'] : null);
        } catch (ValidationException $exception) {
            $request->session()->forget($key);

            return redirect()->route('forms.fill',$id)->withErrors($exception->errors());
        }
        $request->session()->forget($key);

        return redirect()->route('forms.fill',$id)->with('ok', __('تم استلام الطلب للمراجعة.'));
    }

    public function startPage(Request $request, object $form)
    {
        $this->requirePrivateTransport($request);

        return $this->page($form,'start');
    }

    private function challenge(Request $request, object $form, array $state)
    {
        $key = $this->sessionKey($form->id);
        $data = Validator::make($request->only('birth','phone'), ['birth'=>'required|date_format:Y-m-d','phone'=>'required|string|max:30']);
        $answers = $data->fails() ? [] : $data->validated();
        $person = $this->registration->verify($form->organization_id,$state['identity'],
            $answers['birth'] ?? '', $answers['phone'] ?? '', (string) $request->ip());
        if (!$person) {
            return $this->page($form,'challenge',failed:true,identity:$state['identity']);
        }

        $request->session()->regenerate();
        $request->session()->put($key, [
            'identity'=>$state['identity'], 'expires'=>now()->timestamp + self::LIFETIME, 'revision'=>(int) $form->revision,
            'person'=>$person->id, 'fingerprint'=>$this->registration->fingerprint($person), 'nonce'=>bin2hex(random_bytes(32)),
        ]);

        return redirect()->route('forms.registration.show',[$form->id,'update']);
    }

    private function state(Request $request, object $form): ?array
    {
        $key = $this->sessionKey($form->id);
        $state = $request->session()->get($key);
        if (!$state || $state['expires'] <= now()->timestamp || $state['revision'] !== (int) $form->revision) {
            $request->session()->forget($key);

            return null;
        }

        return $state;
    }

    private function verifiedPerson(object $form, ?array $state): ?Beneficiary
    {
        if (!isset($state['person'])) {
            return null;
        }
        $person = Beneficiary::where('organization_id',$form->organization_id)->where('is_active',true)->find($state['person']);

        return $person && hash_equals($state['fingerprint'],$this->registration->fingerprint($person)) ? $person : null;
    }

    private function stepFor(object $form, array $state): string
    {
        if (isset($state['person'])) {
            return 'update';
        }

        return $this->registration->identityIsRegistered($form->organization_id, $state['identity'])
            ? 'challenge' : 'application';
    }

    private function sessionKey(string $id): string
    {
        return 'beneficiary_registration.'.$id;
    }

    private function form(Request $request, string $id): object
    {
        $this->requirePrivateTransport($request);
        $org = app(CanonicalOrganization::class)->get()?->id;
        abort_unless($org,404);

        return DB::table('collection_forms')->where('organization_id',$org)->where('id',$id)
            ->where('kind',BeneficiaryRegistration::KIND)->where('status','published')->first() ?? abort(404);
    }

    private function requirePrivateTransport(Request $request): void
    {
        abort_unless($request->isSecure() || in_array($request->ip(), ['127.0.0.1','::1'], true),403,
            __('يتطلب نموذج التسجيل اتصال HTTPS عند استخدامه من جهاز آخر.'));
    }

    private function page(object $form, string $step, ?Beneficiary $person = null, bool $failed = false, array $draft = [], ?string $identity = null)
    {
        $profile = $draft + ($person ? $this->registration->snapshot($person) : []);
        $nodes = in_array($step,['application','update'],true) ? $this->address->tree($form->organization_id) : collect();
        $path = $this->address->path($form->organization_id,$profile['area_id'] ?? null);

        return response()->view('forms.registration',compact('form','step','profile','nodes','path','failed','person','identity'),
            headers: ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer']);
    }
}

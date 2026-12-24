<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\Membership;
use App\Modules\Core\Services\CanonicalOrganization;
use App\Modules\Forms\FormsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicFormController extends Controller
{
    public function index(Request $request, CanonicalOrganization $canonical)
    {
        $org = $canonical->get()?->id;
        abort_unless($org && Membership::where('organization_id', $org)->where('user_id', $request->user()->id)->where('is_active', true)->exists(),403);
        $forms = DB::table('collection_forms')->where('organization_id', $org)->where('status', 'published')
            ->orderByDesc('created_at')->orderBy('id')->simplePaginate(20);

        return view('forms.index', compact('forms'));
    }

    public function show(Request $request,string $id)
    {
        $form = $this->form($request,$id);
        if ($form->kind === \App\Modules\Forms\BeneficiaryRegistration::KIND) {
            return app(BeneficiaryRegistrationController::class)->startPage($request,$form);
        }
        $fields = json_decode($form->fields,true,flags:JSON_THROW_ON_ERROR);

        return view('forms.fill',['form'=>$form,'fields'=>$fields,'preview'=>false]);
    }

    public function store(Request $request,string $id,FormsService $forms)
    {
        $form = $this->form($request,$id);
        abort_unless($form->kind === 'general',404);
        $forms->submit($form,$request->all(),$request->user());

        return back()->with('ok','تم استلام إجابتك.');
    }

    private function form(Request $request,string $id): object
    {
        $org = app(CanonicalOrganization::class)->get()?->id;
        abort_unless($org,404);
        $form = DB::table('collection_forms')->where('organization_id',$org)->where('status','published')->where('id',$id)->first();
        abort_unless($form,404);
        $user = $request->user();
        if ($user) {
            abort_unless($user->is_active && !$user->must_change_password && Membership::where('organization_id',$org)->where('user_id',$user->id)->where('is_active',true)->exists(),403);
        } elseif (!$form->anonymous) {
            abort(403);
        }

        return $form;
    }
}

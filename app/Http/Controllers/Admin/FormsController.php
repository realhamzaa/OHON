<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Forms\FormsService;
use App\Modules\Forms\BeneficiaryRegistration;
use App\Modules\Imports\Services\Spreadsheet;
use App\Support\QrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormsController extends AdminController
{
    public function __construct(private FormsService $forms, private AccessService $audit, private BeneficiaryRegistration $registration) {}

    public function index(Request $request)
    {
        $org = $this->allow($request, 'forms.manage');
        $rows = DB::table('collection_forms')->where('organization_id', $org)->orderByDesc('created_at')->orderBy('id')->simplePaginate(25);

        return view('admin.forms.index', compact('rows'));
    }

    public function editor(Request $request, ?string $id = null)
    {
        $org = $this->allow($request, 'forms.manage');
        $form = $id ? $this->find($org, $id) : null;
        if (!$form) {
            $data = $request->validate(['kind'=>['nullable',Rule::in(['general',BeneficiaryRegistration::KIND])]]);
            $kind = $data['kind'] ?? null;
            if ($kind !== 'general') {
                return view('admin.forms.create',compact('kind'));
            }
        }
        if ($form?->kind === BeneficiaryRegistration::KIND) {
            $publicUrl = route('forms.fill',$form->id);
            $lanReady = $request->isSecure() && !in_array($request->getHost(),['localhost','127.0.0.1','::1','[::1]'],true);

            return view('admin.forms.registration',compact('form','publicUrl','lanReady'));
        }
        $fields = $form ? json_decode($form->fields, true, flags: JSON_THROW_ON_ERROR) : [];
        $types = FormsService::TYPES;

        return view('admin.forms.edit', compact('form','fields','types'));
    }

    public function createRegistration(Request $request)
    {
        $org = $this->allow($request,'forms.manage');
        $titles = $request->validate(['title'=>'nullable|string|max:200','title_en'=>'nullable|string|max:200']);
        $id = (string) Str::uuid();
        DB::transaction(function () use ($request,$org,$id,$titles) {
            DB::table('collection_forms')->insert([
                'id'=>$id,'organization_id'=>$org,'owner_id'=>$request->user()->id,'kind'=>BeneficiaryRegistration::KIND,
                'title'=>$titles['title'] ?? 'تسجيل بيانات المستفيد',
                'title_en'=>$titles['title_en'] ?? 'Beneficiary registration','anonymous'=>true,
                'fields'=>'[]','created_at'=>now(),'updated_at'=>now(),
            ]);
            $this->audit->audit($request->user(),$org,'form.saved','CollectionForm',$id);
        });

        return redirect()->route('admin.forms.editor',$id);
    }

    public function save(Request $request, ?string $id = null)
    {
        if (!$id && $request->input('kind') === BeneficiaryRegistration::KIND) {
            return $this->createRegistration($request);
        }
        $org = $this->allow($request, 'forms.manage');
        if ($id && $this->find($org, $id)->kind === BeneficiaryRegistration::KIND) {
            $revision = $request->validate(['revision' => 'required|integer|min:1'])['revision'];
            $settings = $this->registration->customize($request->all());
            DB::transaction(function () use ($org, $id, $request, $revision, $settings) {
                $form = $this->find($org, $id, true);
                abort_unless(in_array($form->status, ['draft','paused'], true) && (int) $form->revision === (int) $revision, 409);
                DB::table('collection_forms')->where('id', $id)->update([
                    'fields' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'revision' => $form->revision + 1, 'updated_at' => now(),
                ]);
                $this->audit->audit($request->user(), $org, 'form.saved', 'CollectionForm', $id);
            });

            return redirect()->route('admin.forms.editor', $id)->with('ok', __('تم حفظ تخصيص النموذج.'));
        }
        $data = $this->forms->definition($request->all());
        $id = DB::transaction(function () use ($request, $org, $id, $data) {
            if (!$id) {
                $id = (string) Str::uuid();
                DB::table('collection_forms')->insert($data + ['id'=>$id,'organization_id'=>$org,'owner_id'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            } else {
                $form = $this->find($org, $id, true);
                abort_unless($form->kind === 'general' && in_array($form->status, ['draft','paused'], true), 409);
                DB::table('collection_forms')->where('id',$id)->update($data + ['revision'=>$form->revision+1,'updated_at'=>now()]);
            }
            $this->audit->audit($request->user(),$org,'form.saved','CollectionForm',$id);

            return $id;
        });

        return redirect()->route('admin.forms.editor',$id)->with('ok','تم حفظ النموذج.');
    }

    public function transition(Request $request, string $id)
    {
        $org = $this->allow($request, 'forms.manage');
        $status = $request->validate(['status'=>['required',Rule::in(array_keys(FormsService::STEPS))]])['status'];
        DB::transaction(function () use ($request,$org,$id,$status) {
            $form = $this->find($org,$id,true);
            if (!in_array($status, FormsService::STEPS[$form->status],true)) {
                throw ValidationException::withMessages(['status'=>'انتقال حالة النموذج غير متاح.']);
            }
            DB::table('collection_forms')->where('id',$id)->update(['status'=>$status,'updated_at'=>now()]);
            $this->audit->audit($request->user(),$org,'form.status_changed','CollectionForm',$id,['status'=>$form->status],['status'=>$status]);
        });

        return back()->with('ok','تم تغيير حالة النموذج.');
    }

    public function duplicate(Request $request, string $id)
    {
        $org = $this->allow($request, 'forms.manage');
        $form = $this->find($org,$id);
        $copy = (string) Str::uuid();
        DB::transaction(function () use ($request,$form,$org,$copy) {
            $data = array_intersect_key((array) $form,array_flip(['title','title_en','description','description_en','fields','anonymous','kind']));
            DB::table('collection_forms')->insert($data + ['id'=>$copy,'organization_id'=>$org,'owner_id'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit->audit($request->user(),$org,'form.duplicated','CollectionForm',$copy,null,['source_id'=>$form->id]);
        });

        return redirect()->route('admin.forms.editor',$copy);
    }

    public function print(Request $request, string $id)
    {
        $org = $this->allow($request, 'forms.manage');
        $form = $this->find($org, $id);
        abort_unless($form->status === 'published', 404);
        $templates = ['poster'=>'ملصق A4', 'cards'=>'بطاقتان على ورقة A4', 'mono'=>'ملصق أبيض وأسود'];
        $template = $request->validate(['template'=>['nullable',Rule::in(array_keys($templates))]])['template'] ?? 'poster';
        $publicUrl = route('forms.fill', ['id'=>$id, 'lang'=>app()->getLocale()]);
        $host = $request->getHost();
        $local = in_array($host, ['localhost','::1','[::1]'], true)
            || (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && str_starts_with($host, '127.'))
            || str_ends_with($host, '.localhost');
        $requiresHttps = $form->kind === BeneficiaryRegistration::KIND && !$request->isSecure();
        $qrImage = 'data:image/svg+xml;base64,'.base64_encode(QrCode::svg($publicUrl));
        $organization = DB::table('organizations')->where('id', $org)->value('name');

        return view('admin.forms.print', compact('form','templates','template','publicUrl','local','requiresHttps','qrImage','organization'));
    }

    public function preview(Request $request, string $id)
    {
        $form = $this->find($this->allow($request, 'forms.manage'),$id);
        if ($form->kind === BeneficiaryRegistration::KIND) {
            $nodes = app(\App\Modules\Geo\Services\AddressService::class)->tree($form->organization_id);

            return view('forms.registration',['form'=>$form,'step'=>'preview','nodes'=>$nodes,'path'=>[],'profile'=>[],'person'=>null,'failed'=>false]);
        }
        $fields = json_decode($form->fields,true,flags:JSON_THROW_ON_ERROR);

        return view('forms.fill',['form'=>$form,'fields'=>$fields,'preview'=>true]);
    }

    public function submissions(Request $request, string $id)
    {
        $form = $this->find($this->allow($request, 'forms.review'),$id);
        if ($form->kind === BeneficiaryRegistration::KIND) {
            $this->allow($request,'portal.review');

            return redirect()->route('admin.portal.index',['form'=>$form->id]);
        }
        $rows = $this->submissionQuery($request,$id)->simplePaginate(25)->withQueryString();

        return view('admin.forms.submissions',['form'=>$form,'rows'=>$rows,'forms'=>$this->forms]);
    }

    public function export(Request $request, string $id)
    {
        $org = $this->allow($request, 'forms.review');
        abort_unless($this->find($org,$id)->kind === 'general',404);
        $query = $this->submissionQuery($request,$id);
        $this->audit->audit($request->user(),$org,'form.submissions_exported','CollectionForm',$id);

        return response()->streamDownload(function () use ($query) {
            $rows = (function () use ($query) {
                foreach ($query->lazy(250) as $row) {
                    $answers = json_decode($row->answers,true,flags:JSON_THROW_ON_ERROR);
                    foreach (json_decode($row->fields,true,flags:JSON_THROW_ON_ERROR) as $field) {
                        yield [$row->id,$row->revision,$row->created_at,$row->submitted_by,$row->status,$field['label'],$field['label_en'],$this->forms->answer($field,$answers[$field['key']] ?? null)];
                    }
                }
            })();
            Spreadsheet::outputXlsx(['Submission','Revision','Submitted at','Submitted by','Status','Question (AR)','Question (EN)','Answer'],$rows);
        },'form-submissions.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'private, no-store']);
    }

    public function review(Request $request, string $id, string $submission)
    {
        $org = $this->allow($request, 'forms.review');
        abort_unless($this->find($org,$id)->kind === 'general',404);
        $data = $request->validate(['status'=>'required|in:approved,rejected','review_note'=>'nullable|required_if:status,rejected|string|max:2000']);
        DB::transaction(function () use ($request,$org,$id,$submission,$data) {
            $row = DB::table('collection_submissions')->where('form_id',$id)->where('id',$submission)->lockForUpdate()->first();
            abort_unless($row,404);
            abort_unless($row->status === 'pending',409);
            DB::table('collection_submissions')->where('id',$submission)->update($data + ['reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
            $this->audit->audit($request->user(),$org,'form.submission_reviewed','CollectionSubmission',$submission,['status'=>$row->status],['status'=>$data['status']]);
        });

        return back()->with('ok','تم حفظ قرار المراجعة.');
    }

    private function find(string $org,string $id,bool $lock = false): object
    {
        return DB::table('collection_forms')->where('organization_id',$org)->where('id',$id)
            ->when($lock,fn ($query)=>$query->lockForUpdate())->first() ?? abort(404);
    }

    private function submissionQuery(Request $request,string $id)
    {
        $filters = $request->validate(['q'=>'nullable|string|max:120','status'=>'nullable|in:pending,approved,rejected']);
        $term = mb_strtolower(trim($filters['q'] ?? ''));
        $like = '%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%';

        return DB::table('collection_submissions')->where('form_id',$id)
            ->when(isset($filters['status']),fn ($query)=>$query->where('status',$filters['status']))
            ->when($term !== '',fn ($query)=>$query->whereRaw("lower(cast(answers as text)) like ? escape '!'",[$like]))
            ->orderByDesc('created_at')->orderBy('id');
    }
}

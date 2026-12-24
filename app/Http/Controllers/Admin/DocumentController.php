<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Reports\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DocumentController extends AdminController
{
    public function __construct(private DocumentService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'documents.manage');
        $q = DB::table('documents')->where('organization_id', $org);
        if ($t = $r->query('type')) {
            $q->where('type', $t);
        }
        if ($s = $r->query('status')) {
            $q->where('status', $s);
        }
        $receipts = DB::table('distribution_receipts')->join('campaigns', 'campaigns.id', '=', 'distribution_receipts.campaign_id')->where('distribution_receipts.organization_id', $org)
            ->whereNull('distribution_receipts.cancelled_at')
            ->orderByDesc('distribution_receipts.created_at')->limit(15)->get(['distribution_receipts.id', 'distribution_receipts.recipient_name', 'distribution_receipts.created_at', 'campaigns.name as campaign']);

        return view('admin.documents.index', ['docs' => $q->orderByDesc('issued_at')->orderByDesc('seq')->paginate(20)->withQueryString(), 'receipts' => $receipts, 'reports' => ReportService::REPORTS]);
    }

    public function issueReport(Request $r)
    {
        $org = $this->allow($r, 'documents.manage');
        $d = $this->validateAr($r, ['key' => 'required|string|max:40','campaign_id'=>'nullable|uuid','area_id'=>'nullable|uuid'], ['key' => 'التقرير']);
        abort_unless(isset(ReportService::REPORTS[$d['key']]), 404);
        $this->allow($r, ReportService::REPORTS[$d['key']]['perm']);
        $filters = $r->only(['campaign_id', 'area_id', 'national_id', 'from', 'to', 'action']);
        $doc = $this->svc->issue($org, 'REP', $this->svc->buildReport($org, $d['key'], $filters), ['source' => 'report', 'key' => $d['key'], 'filters' => $filters], $r->user());

        return redirect()->route('admin.documents.show', $doc->id)->with('ok', 'تم إصدار الوثيقة ' . $doc->number);
    }

    public function issueList(Request $r, string $version)
    {
        $org = $this->allow($r, 'documents.manage');
        $this->allow($r, 'lists.manage');
        $doc = $this->svc->issue($org, 'LST', $this->svc->buildList($org, $version), ['source' => 'list', 'version_id' => $version], $r->user());

        return redirect()->route('admin.documents.show', $doc->id)->with('ok', 'تم إصدار الوثيقة ' . $doc->number);
    }

    public function issueDelivery(Request $r, string $receipt)
    {
        $org = $this->allow($r, 'documents.manage');
        $doc = $this->svc->issue($org, 'DLV', $this->svc->buildDelivery($org, $receipt), ['source' => 'delivery', 'receipt_id' => $receipt], $r->user());

        return redirect()->route('admin.documents.show', $doc->id)->with('ok', 'تم إصدار الوثيقة ' . $doc->number);
    }

    public function issueEvent(Request $r)
    {
        $org = $this->allow($r, 'documents.manage');
        $d = $this->validateAr($r, ['title' => 'required|string|max:200', 'body' => 'required|string|max:5000'], ['title' => 'العنوان', 'body' => 'النص']);
        $doc = $this->svc->issue($org, 'EVT', $this->svc->buildEvent($d['title'], $d['body']), ['source' => 'event'], $r->user());

        return redirect()->route('admin.documents.show', $doc->id)->with('ok', 'تم إصدار الوثيقة ' . $doc->number);
    }

    public function show(Request $r, string $document)
    {
        $org = $this->allow($r, 'documents.manage');
        $d = DB::table('documents')->where('id', $document)->where('organization_id', $org)->first();
        abort_unless($d, 404);
        $url = route('documents.verify', $d->number);

        return view('admin.documents.show', ['d' => $d, 'content' => $this->svc->content($d), 'url' => $url, 'qr' => $this->svc->qrSvg($url), 'check' => $this->svc->verify($d->number),
            'typeName' => DocumentService::typeName($d->type), 'isEvent' => (json_decode((string) $d->meta, true)['source'] ?? 'event') === 'event']);
    }

    public function download(Request $r, string $document)
    {
        $org = $this->allow($r, 'documents.manage');
        $d = DB::table('documents')->where('id', $document)->where('organization_id', $org)->first();
        abort_unless($d && Storage::disk('local')->exists($d->content_path), 404);

        return Storage::disk('local')->download($d->content_path, $d->number . '.json');
    }

    public function cancel(Request $r, string $document)
    {
        $org = $this->allow($r, 'documents.manage');
        $d = $this->validateAr($r, ['reason' => 'required|string|max:500'], ['reason' => 'سبب الإلغاء']);
        $this->svc->cancel($org, $document, $d['reason'], $r->user());

        return back()->with('ok', 'تم إلغاء الوثيقة. رقمها محفوظ ولن يُعاد استخدامه.');
    }

    public function replace(Request $r, string $document)
    {
        $org = $this->allow($r, 'documents.manage');
        $d = $this->validateAr($r, ['body' => 'nullable|string|max:5000'], ['body' => 'النص']);
        $new = $this->svc->replace($org, $document, $d['body'] ?? null, $r->user());

        return redirect()->route('admin.documents.show', $new->id)->with('ok', 'تم إصدار وثيقة بديلة: ' . $new->number);
    }
}

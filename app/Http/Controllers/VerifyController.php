<?php

namespace App\Http\Controllers;

use App\Modules\Documents\Services\DocumentService;
use Illuminate\Http\Request;

/** Public document verification. Shows only number, type, status, dates and integrity checks: no personal data. */
class VerifyController extends Controller
{
    public function show(Request $r, DocumentService $svc, string $number)
    {
        $uploaded = null;
        if ($r->isMethod('post')) {
            $r->validate(['file' => ['required', 'file', 'max:5120']], ['file.required' => 'اختر الملف.']);
            $uploaded = hash_file('sha256', $r->file('file')->getRealPath());
        }

        return view('documents.verify', ['number' => $number, 'v' => $svc->verify($number, $uploaded)]);
    }
}

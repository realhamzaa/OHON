@extends('layouts.app')
@section('title', 'لوحة التحكم')
@section('width', 'max-w-6xl')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-2">
    <div>
        <h1>أهلاً {{ auth()->user()->name }}</h1>
        <p class="text-slate-500">ملخص سريع لما يحدث الآن</p>
    </div>
    <details class="relative">
        <summary class="btn btn-light btn-sm cursor-pointer">تخصيص اللوحة</summary>
        <form method="POST" action="{{ route('admin.dashboard.widgets') }}" class="card absolute end-0 z-20 mt-2 w-64 space-y-2 shadow-xl">
            @csrf
            @foreach ($widgets as $key => $w)
                <label class="flex items-center gap-2"><input type="checkbox" name="visible[]" value="{{ $key }}" @checked(! in_array($key, $hidden, true))> {{ $w['title'] }}</label>
            @endforeach
            <button class="btn btn-primary btn-sm w-full">حفظ</button>
        </form>
    </details>
</div>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($widgets as $key => $w)
        @continue(in_array($key, $hidden, true))
        <section class="card">
            <h2 class="mb-3 text-slate-700">{{ $w['title'] }}</h2>
            @isset($w['data'])
                @if (count($w['data']))
                    <div class="grid grid-cols-2 gap-3">
                        @foreach ($w['data'] as $label => $n)
                            <div class="rounded-lg bg-slate-50 p-3"><div class="stat">{{ $n }}</div><div class="text-sm text-slate-600">{{ $label }}</div></div>
                        @endforeach
                    </div>
                @else
                    <p class="empty !p-3">لا توجد بيانات بعد.</p>
                @endif
            @else
                @forelse ($w['rows'] as $row)
                    <div class="flex items-center justify-between border-b border-slate-100 py-2 last:border-0"><span>{{ $row[0] }}</span><b class="text-emerald-800">{{ $row[1] }}</b></div>
                @empty
                    <p class="empty !p-3">لا توجد بيانات بعد.</p>
                @endforelse
            @endisset
        </section>
    @endforeach
</div>
@endsection

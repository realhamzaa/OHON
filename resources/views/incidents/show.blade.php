@extends('layouts.app')
@section('title', $incident->title)
@section('content')
<x-page-heading :title="$incident->title">
    <x-slot:actions><a class="btn btn-light" href="{{ route('incidents.index') }}">{{ __('البلاغات التشغيلية') }}</a></x-slot:actions>
</x-page-heading>
<div class="module-split">
    <div class="space-y-3">
        <section class="card space-y-3">
            <div class="flex flex-wrap gap-2">
                <x-badge>{{ __(\App\Support\Labels::INCIDENT_STATES[$incident->status]) }}</x-badge>
                <x-badge>{{ __(\App\Support\Labels::INCIDENT_PRIORITY[$incident->priority]) }}</x-badge>
                <x-badge>{{ __(\App\Support\Labels::INCIDENT_CATEGORIES[$incident->category]) }}</x-badge>
            </div>
            <p class="whitespace-pre-wrap">{{ $incident->description }}</p>
            @if ($incident->attachment)<a class="btn btn-light" href="{{ route('incidents.attachment',$incident->id) }}">{{ __('تنزيل المرفق') }}</a>@endif
            @if ($incident->resolution)<div><h2>{{ __('نتيجة البلاغ') }}</h2><p class="whitespace-pre-wrap">{{ $incident->resolution }}</p></div>@endif
        </section>
        <section class="card">
            <div class="panel-heading"><h2>{{ __('سجل البلاغ') }}</h2></div>
            <ul class="panel-list">
                @foreach ($events as $entry)
                    <li><div>
                        <strong>{{ __(\App\Support\Labels::INCIDENT_EVENTS[$entry->action]) }}</strong>
                        @if ($entry->actor)<div class="record-meta">{{ $entry->actor }}</div>@endif
                        @if ($entry->internal_note)<p class="whitespace-pre-wrap">{{ $entry->internal_note }}</p>@endif
                        @php $changes = json_decode((string)$entry->changes,true) ?: []; @endphp
                        @if (isset($changes['status']['new']))<p>{{ __(\App\Support\Labels::INCIDENT_STATES[$changes['status']['new']]) }}</p>@endif
                        @if (isset($changes['priority']['new']))<p>{{ __(\App\Support\Labels::INCIDENT_PRIORITY[$changes['priority']['new']]) }}</p>@endif
                        @if (array_key_exists('assignee_id',$changes))<p>{{ __('تغيّر الموظف المسؤول') }}</p>@endif
                        @if (isset($changes['resolution']['new']))<p>{{ __('حُدّثت نتيجة البلاغ') }}</p>@endif
                    </div><time dir="ltr">{{ substr($entry->created_at,0,16) }}</time></li>
                @endforeach
            </ul>
            {{ $events->links() }}
        </section>
    </div>
    @if ($manage)
        <form method="POST" action="{{ route('incidents.update',$incident->id) }}" class="card space-y-3">
            @csrf @method('PATCH')
            <h2>{{ __('إدارة البلاغ') }}</h2>
            <x-select name="status" :label="__('الحالة')" :value="$incident->status" :options="array_map(fn($label)=>__($label),array_intersect_key(\App\Support\Labels::INCIDENT_STATES,array_flip([$incident->status,...\App\Http\Controllers\Incidents\IncidentController::STEPS[$incident->status]])))" />
            <x-select name="priority" :label="__('الأولوية')" :value="$incident->priority" :options="array_map(fn($label)=>__($label),\App\Support\Labels::INCIDENT_PRIORITY)" />
            <x-select name="assignee_id" :label="__('الموظف المسؤول')" :value="$incident->assignee_id" :options="$assignees" placeholder="—" />
            <label class="block">{{ __('نتيجة البلاغ') }}<textarea class="mt-1 w-full" name="resolution" rows="3">{{ old('resolution',$incident->resolution) }}</textarea></label>
            <label class="block">{{ __('ملاحظة داخلية') }}<textarea class="mt-1 w-full" name="internal_note" rows="3"></textarea></label>
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </form>
    @endif
</div>
@endsection

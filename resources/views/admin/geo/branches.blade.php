@foreach ($children->get($parent, []) as $a)
    <details class="rounded-lg border bg-white p-3" @if ($searching) open @endif>
        <summary class="cursor-pointer">
            <strong dir="auto">{{ $a->displayName() }}</strong>
            <span class="text-sm text-slate-600">· {{ $levels[$a->level] ?? $a->level }} · {{ $a->children_count }} {{ __('فروع') }}</span>
            @unless ($a->is_active)<x-badge tone="slate">{{ __('غير نشطة') }}</x-badge>@endunless
        </summary>
        @include('admin.geo.branch-actions')
        <div class="ms-3 mt-3 space-y-2 border-s ps-3">
            @include('admin.geo.branches', ['parent'=>$a->id])
        </div>
    </details>
@endforeach

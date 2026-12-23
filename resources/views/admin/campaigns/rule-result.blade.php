@if (isset($check['checks']))
    <strong>{{ $check['match']==='all' ? __('كل الشروط') : __('أي شرط') }}</strong>
    <ul class="ms-5 list-disc">
        @foreach ($check['checks'] as $child)<li>@include('admin.campaigns.rule-result',['check'=>$child])</li>@endforeach
    </ul>
@else
    {{ __(\App\Modules\Campaigns\Services\EligibilityRules::FIELDS[$check['field']]) }}
    <x-badge :tone="$check['matches'] ? 'success' : 'slate'">{{ $check['matches'] ? __('مطابق') : __('غير مطابق') }}</x-badge>
@endif

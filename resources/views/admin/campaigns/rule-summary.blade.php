@if (isset($node['rules']))
    <strong>{{ $node['match']==='all' ? __('كل الشروط') : __('أي شرط') }}</strong>
    <ul class="ms-5 list-disc">
        @foreach ($node['rules'] as $child)
            <li>@include('admin.campaigns.rule-summary',['node'=>$child])</li>
        @endforeach
    </ul>
@else
    @php
        $value=$node['value'];
        $labels=['eq'=>'يساوي','ne'=>'لا يساوي','gte'=>'على الأقل','lte'=>'على الأكثر'];
        $value=$ruleLabels[$node['field']][$value] ?? $value;
    @endphp
    {{ __(\App\Modules\Campaigns\Services\EligibilityRules::FIELDS[$node['field']]) }} {{ __($labels[$node['op']]) }} <bdi>{{ $value }}</bdi>
    @isset($node['aid_type_id']) · {{ $ruleLabels['previous_type'][$node['aid_type_id']] ?? $node['aid_type_id'] }}@endisset
    @isset($node['campaign_id']) · {{ $ruleLabels['previous_campaign'][$node['campaign_id']] ?? $node['campaign_id'] }}@endisset
    @isset($node['window_days']) · {{ __('الفترة بالأيام') }} <bdi>{{ $node['window_days'] }}</bdi>@endisset
@endif

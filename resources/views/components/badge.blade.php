@props(['tone' => 'slate'])
@php($cls = ['green' => 'bg-emerald-100 text-emerald-900', 'success' => 'bg-emerald-100 text-emerald-900', 'amber' => 'bg-amber-100 text-amber-900', 'red' => 'bg-red-100 text-red-900', 'blue' => 'bg-sky-100 text-sky-900'][$tone] ?? 'bg-slate-200 text-slate-800')
<span {{ $attributes->merge(['class' => "inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold $cls"]) }}>{{ $slot }}</span>

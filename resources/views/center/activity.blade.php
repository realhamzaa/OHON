@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('سجل نشاط المركز'))
@section('width', 'max-w-3xl')
@section('content')
<x-page-heading :title="__('سجل نشاط المركز')" :description="$center->name" />
@forelse ($rows as $x)
    <div class="border-b py-2 text-sm">{{ \App\Support\Labels::action($x->action) }} - {{ $x->who ?? \App\Support\LocalizedText::display('النظام') }} - {{ $x->created_at }}</div>
@empty
    <div class="empty">{{ \App\Support\LocalizedText::display('لا يوجد نشاط مسجّل بعد.') }}</div>
@endforelse
<div class="mt-3">{{ $rows->links() }}</div>
@endsection

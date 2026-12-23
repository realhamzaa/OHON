@props(['paginator'])
@if ($paginator->hasPages())
    <div class="mt-3 flex flex-col items-center gap-2 sm:flex-row sm:justify-between">
        <span class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('عرض') }} {{ $paginator->firstItem() }} - {{ $paginator->lastItem() }} {{ \App\Support\LocalizedText::display('من') }} {{ $paginator->total() }}</span>
        {{ $paginator->links() }}
    </div>
@endif

@props(['id', 'title' => null, 'drawer' => false])
{{-- Open with: <button data-open-modal="{{ $id }}">. Close with Esc, the close button, or a click outside. --}}
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" class="{{ $drawer ? 'drawer m-0 ms-auto h-full max-h-none w-96 max-w-full rounded-none' : 'rounded-xl' }} p-0 shadow-xl backdrop:bg-black/50">
    <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" data-close-modal aria-label="{{ \App\Support\LocalizedText::display('إغلاق') }}">✕</button>
    </div>
    <div class="p-4">{{ $slot }}</div>
</dialog>

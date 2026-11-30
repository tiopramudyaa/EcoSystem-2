<section class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3.5 border-b border-gray-100">
        <h3 class="text-sm font-bold text-gray-800">Question categories</h3>
    </div>
    <div class="p-5 space-y-2">
        @foreach($categories as $category)
            <details class="rounded-lg border border-gray-200 {{ $category->is_active ? '' : 'opacity-60' }}">
                <summary class="cursor-pointer px-4 py-2.5 text-sm">
                    {{ $category->name }} · {{ $category->sort_order }} @unless($category->is_active) · switched off @endunless
                </summary>
                <div class="px-4 pb-4 pt-2 border-t border-gray-100 space-y-3">
                    @if($canEdit)
                        <form method="POST" action="{{ $r('categories.update', $category) }}" class="grid md:grid-cols-2 gap-3">
                            @csrf
                            <label class="{{ $label }}">Name (Indonesian)<input class="{{ $input }}" name="name" value="{{ $category->name }}" required maxlength="255"></label>
                            <label class="{{ $label }}">Name (English)<input class="{{ $input }}" name="name_en" value="{{ $category->name_en }}" maxlength="255"></label>
                            <label class="{{ $label }}">Order<input class="{{ $input }}" name="sort_order" type="number" min="0" value="{{ $category->sort_order }}" required></label>
                            <label class="self-center text-sm"><input name="is_active" type="checkbox" value="1" @checked($category->is_active)> Active</label>
                            <div><button class="{{ $btn }}">Save category</button></div>
                        </form>
                    @endif
                    @if($canDelete)
                        <form method="POST" action="{{ $r('categories.destroy', $category) }}" data-confirm="Remove this category? Categories with questions will be switched off." data-confirm-variant="danger">
                            @csrf
                            <button class="text-xs text-red-600 font-semibold">Remove category</button>
                        </form>
                    @endif
                </div>
            </details>
        @endforeach
        @if($canCreate)
            <details class="rounded-lg border border-dashed border-indigo-300">
                <summary class="cursor-pointer px-4 py-2.5 text-sm font-semibold primary-text">Add a category</summary>
                <form method="POST" action="{{ $r('categories.store') }}" class="px-4 pb-4 pt-2 grid md:grid-cols-2 gap-3">
                    @csrf
                    <label class="{{ $label }}">Name (Indonesian)<input class="{{ $input }}" name="name" required maxlength="255"></label>
                    <label class="{{ $label }}">Name (English)<input class="{{ $input }}" name="name_en" maxlength="255"></label>
                    <label class="{{ $label }}">Order<input class="{{ $input }}" name="sort_order" type="number" min="0" value="500" required></label>
                    <div class="md:col-span-2"><button class="{{ $btn }}">Add category</button></div>
                </form>
            </details>
        @endif
    </div>
</section>

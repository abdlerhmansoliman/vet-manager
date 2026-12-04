@extends('layouts.landlord')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('landlord.plans.index') }}" class="text-xs font-semibold text-[#475569] hover:text-[#0d9488]">&larr; Back to Plans</a>
        <h1 class="text-2xl font-bold text-[#0f172a] mt-1">Edit Plan: {{ $plan->name }}</h1>
    </div>

    <form action="{{ route('landlord.plans.update', $plan) }}" method="POST" class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-4">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Plan Name *</label>
                <input type="text" name="name" value="{{ old('name', $plan->name) }}" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Slug</label>
                <input type="text" value="{{ $plan->slug }}" disabled class="w-full px-3.5 py-2.5 rounded-xl bg-[#f1f5f9] border border-[#e2e8f0] text-[#94a3b8] font-mono text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Monthly Price *</label>
                <input type="number" step="0.01" min="0" name="price_monthly" value="{{ old('price_monthly', $plan->price_monthly) }}" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Yearly Price *</label>
                <input type="number" step="0.01" min="0" name="price_yearly" value="{{ old('price_yearly', $plan->price_yearly) }}" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Currency *</label>
                <input type="text" name="currency" value="{{ old('currency', $plan->currency) }}" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Storage Limit (GB) *</label>
                <input type="number" min="1" name="storage_limit_gb" value="{{ old('storage_limit_gb', round($plan->storage_limit_bytes / 1073741824)) }}" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Max Staff (blank = unlimited)</label>
                <input type="number" min="1" name="max_staff" value="{{ old('max_staff', $plan->max_staff) }}" class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#475569] mb-1">Sort Order</label>
                <input type="number" min="0" name="sort_order" value="{{ old('sort_order', $plan->sort_order) }}" class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-[#475569] mb-1">Description</label>
            <textarea name="description" rows="2" class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">{{ old('description', $plan->description) }}</textarea>
        </div>

        <label class="inline-flex items-center gap-2 text-xs text-[#475569] cursor-pointer">
            <input type="checkbox" name="is_active" value="1" {{ $plan->is_active ? 'checked' : '' }} class="rounded border-[#e2e8f0] text-[#0d9488] focus:ring-0">
            <span>Active (available for new subscriptions)</span>
        </label>

        <div class="flex justify-end gap-3 pt-4 border-t border-[#f1f5f9]">
            <a href="{{ route('landlord.plans.index') }}" class="px-4 py-2.5 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] text-[#0f172a] text-xs font-semibold">Cancel</a>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                Save Plan
            </button>
        </div>
    </form>
</div>
@endsection

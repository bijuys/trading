@if (session('status'))
    <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)" x-transition
         class="mb-4 flex items-start gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-800 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-200">
        <x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0"/>
        <span class="flex-1">{{ session('status') }}</span>
        <button @click="show = false" class="opacity-60 hover:opacity-100" aria-label="Dismiss"><x-icon name="close" class="h-4 w-4"/></button>
    </div>
@endif
@if (session('error'))
    <div class="mb-4 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300" role="alert">
        <span class="flex-1">{{ session('error') }}</span>
    </div>
@endif
@if ($errors->any() && ! ($hideErrorSummary ?? false))
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
        <ul class="list-disc space-y-0.5 pl-4">
            @foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
@endif

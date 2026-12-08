{{-- Floating AI assistant (bottom-right) --}}
<div x-data="chatWidget({ historyUrl: '{{ route('chat.history') }}', sendUrl: '{{ route('chat.send') }}' })" class="fixed bottom-5 right-5 z-50">
    <div x-show="open" x-cloak x-transition.origin.bottom.right
         class="mb-3 flex h-[min(600px,calc(100vh-7rem))] w-[min(400px,calc(100vw-2.5rem))] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-white/10 dark:bg-ink-800">
        <div class="flex items-center gap-3 bg-gradient-to-r from-brand-700 to-brand-600 px-4 py-3 text-white">
            <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/15"><x-icon name="sparkles" class="h-5 w-5"/></div>
            <div class="flex-1">
                <p class="text-sm font-bold">Tradingwise AI</p>
                <p class="text-[11px] text-brand-100">Knows the live Nifty context · not investment advice</p>
            </div>
            <button @click="clear" x-show="messages.length" class="rounded-lg p-1.5 hover:bg-white/10" title="Clear conversation"><x-icon name="trash" class="h-4 w-4"/></button>
            <button @click="open=false" class="rounded-lg p-1.5 hover:bg-white/10" aria-label="Close"><x-icon name="close" class="h-4 w-4"/></button>
        </div>

        <div x-ref="log" class="flex-1 space-y-3 overflow-y-auto p-4 scroll-thin">
            <template x-if="!messages.length">
                <div class="space-y-3">
                    <p class="text-sm t-muted">Hi {{ \Illuminate\Support\Str::words(auth()->user()->name, 1, '') }}! Ask me about today's market, option concepts, levels or risk management.</p>
                    <div class="flex flex-col gap-2">
                        <template x-for="s in suggestions" :key="s">
                            <button @click="send(s)" class="rounded-xl border border-slate-200 px-3 py-2 text-left text-xs font-medium hover:border-brand-300 hover:bg-brand-50 dark:border-white/10 dark:hover:bg-brand-500/10" x-text="s"></button>
                        </template>
                    </div>
                </div>
            </template>
            <template x-for="(m, i) in messages" :key="i">
                <div class="flex" :class="m.role === 'user' ? 'justify-end' : 'justify-start'">
                    <div class="max-w-[85%] rounded-2xl px-3.5 py-2.5 text-sm leading-relaxed"
                         :class="m.role === 'user' ? 'rounded-br-md bg-brand-600 text-white' : 'prose-chat rounded-bl-md bg-slate-100 text-slate-800 dark:bg-white/5 dark:text-slate-100'">
                        <template x-if="m.role === 'user'"><p class="whitespace-pre-wrap" x-text="m.content"></p></template>
                        <template x-if="m.role !== 'user'"><div x-html="md(m.content)"></div></template>
                    </div>
                </div>
            </template>
            <div x-show="sending" class="flex gap-1 px-2 py-1">
                <span class="h-2 w-2 animate-bounce rounded-full bg-brand-400"></span><span class="h-2 w-2 animate-bounce rounded-full bg-brand-400 [animation-delay:120ms]"></span><span class="h-2 w-2 animate-bounce rounded-full bg-brand-400 [animation-delay:240ms]"></span>
            </div>
            <p x-show="error" x-cloak class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300" x-text="error"></p>
        </div>

        <form @submit.prevent="send()" class="border-t border-slate-100 p-3 dark:border-white/5">
            <div class="flex items-end gap-2">
                <textarea x-ref="input" x-model="input" rows="1" maxlength="2000" placeholder="Ask anything about the market…"
                          @keydown.enter.prevent="if (!$event.shiftKey) send(); else input += '\n'"
                          class="input max-h-32 min-h-[42px] resize-none"></textarea>
                <button class="btn-primary h-[42px] px-3" :disabled="sending || !input.trim()" aria-label="Send"><x-icon name="send" class="h-4 w-4"/></button>
            </div>
        </form>
    </div>

    <button @click="toggle" class="ml-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-600 text-white shadow-xl shadow-brand-600/30 transition hover:scale-105 hover:bg-brand-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300" aria-label="Open AI assistant">
        <span x-show="!open"><x-icon name="sparkles" class="h-6 w-6"/></span>
        <span x-show="open" x-cloak><x-icon name="close" class="h-6 w-6"/></span>
    </button>
</div>

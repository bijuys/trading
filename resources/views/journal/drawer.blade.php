{{-- Quick-entry slide-over. Keyboard: N = new · Ctrl/⌘+Enter = save · Esc = close · Ctrl+V = paste screenshot --}}
<div x-show="open" x-cloak class="fixed inset-0 z-[60]" aria-modal="true" role="dialog">
    <div class="absolute inset-0 bg-black/40" @click="close()" x-transition.opacity></div>

    <div class="absolute inset-y-0 right-0 flex w-full max-w-2xl flex-col bg-white shadow-2xl dark:bg-ink-800"
         x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
         @dragover.prevent @drop.prevent="addFiles($event.dataTransfer.files)">

        {{-- Header --}}
        <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 dark:border-white/5">
            <h2 class="text-base font-bold" x-text="form.id ? 'Edit trade' : 'Log a trade'"></h2>
            <span x-show="form.imported" x-cloak class="chip-blue" x-text="'Imported · ' + (form.source || '').replace(/^./, c => c.toUpperCase())"></span>
            <span class="hidden text-[11px] t-muted sm:inline"><kbd class="rounded border px-1 dark:border-white/10">Ctrl</kbd>+<kbd class="rounded border px-1 dark:border-white/10">Enter</kbd> save · <kbd class="rounded border px-1 dark:border-white/10">Esc</kbd> close</span>
            <button @click="close()" class="ml-auto rounded-lg p-1.5 hover:bg-slate-100 dark:hover:bg-white/5" aria-label="Close"><x-icon name="close" class="h-5 w-5"/></button>
        </div>

        <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4 scroll-thin" @keydown.enter.ctrl.prevent="save(false)">
            <p x-show="form.imported" x-cloak class="rounded-xl bg-brand-50 px-3 py-2 text-xs text-brand-800 dark:bg-brand-500/10 dark:text-brand-200">
                Entry, exit, times, quantity and charges came from your broker. Add your stop-loss, target, strategy, thoughts and rating below — later syncs keep what you write.
            </p>

            {{-- 1. Side --}}
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="form.direction = 'buy'" class="rounded-xl border-2 py-3 text-base font-extrabold tracking-wide transition"
                        :class="form.direction === 'buy' ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-200 text-slate-500 hover:border-brand-300 dark:border-white/10'">BUY / LONG</button>
                <button type="button" @click="form.direction = 'sell'" class="rounded-xl border-2 py-3 text-base font-extrabold tracking-wide transition"
                        :class="form.direction === 'sell' ? 'border-red-600 bg-red-600 text-white' : 'border-slate-200 text-slate-500 hover:border-red-300 dark:border-white/10'">SELL / SHORT</button>
            </div>

            {{-- 2. Instrument --}}
            <div class="relative" @click.outside="showResults = false">
                <label class="label" for="j-instrument">Instrument</label>
                <div class="relative">
                    <input id="j-instrument" x-ref="instrument" x-model="q" @input="onType()" @focus="results.length && (showResults = true)"
                           @keydown.down.prevent="navResults(1)" @keydown.up.prevent="navResults(-1)" @keydown.enter.prevent="pickActive()" @keydown.tab="showResults = false"
                           autocomplete="off" placeholder="Type e.g. nifty 24000 ce, banknifty fut, reliance" class="input pr-10 text-base"
                           :class="err('symbol') && 'border-red-400'">
                    <span x-show="searching" class="absolute right-3 top-2.5 h-5 w-5 animate-spin rounded-full border-2 border-brand-500 border-t-transparent"></span>
                </div>
                <p class="field-error" x-show="err('symbol')" x-text="err('symbol')"></p>
                <div x-show="showResults" x-cloak class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl scroll-thin dark:border-white/10 dark:bg-ink-700">
                    <template x-for="(i, idx) in results" :key="i.symbol">
                        <button type="button" @click="pick(i)" @mouseenter="activeIdx = idx" class="flex w-full items-center gap-3 px-3 py-2 text-left text-sm"
                                :class="idx === activeIdx ? 'bg-brand-50 dark:bg-brand-500/10' : ''">
                            <span class="chip-flat w-16 justify-center" x-text="segmentLabel(i.segment)"></span>
                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold" x-text="i.name"></span><span class="block truncate text-[11px] t-muted" x-text="i.symbol"></span></span>
                            <span class="text-right text-[11px] t-muted"><span x-show="i.expiry_label" x-text="'Exp ' + i.expiry_label"></span><br><span x-show="i.lot_size > 1" x-text="'Lot ' + i.lot_size"></span></span>
                        </button>
                    </template>
                    <p x-show="searchNote" class="px-3 py-2 text-xs t-muted" x-text="searchNote"></p>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <template x-for="s in ['equity','futures','options']" :key="s">
                        <button type="button" @click="form.segment = s" :disabled="!!form.instrument_id" class="rounded-full border px-3 py-1 font-semibold disabled:cursor-default"
                                :class="form.segment === s ? 'border-brand-600 bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300' : 'border-slate-200 t-muted dark:border-white/10'" x-text="segmentLabel(s)"></button>
                    </template>
                    <span x-show="form.instrument_id" class="t-muted">
                        <span x-show="form.expiry" x-text="'Expiry ' + form.expiry"></span>
                        <span x-show="form.lot_size > 1" x-text="' · Lot size ' + form.lot_size"></span>
                    </span>
                    <span x-show="!form.instrument_id && q.length > 1" class="t-muted">Manual symbol — pick the segment</span>
                </div>
            </div>

            {{-- 3. Entry --}}
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div x-show="form.lot_size > 1">
                    <label class="label">Lots</label>
                    <input x-ref="lots" type="number" min="0" step="1" x-model="lots" inputmode="numeric" class="input num">
                </div>
                <div :class="form.lot_size > 1 ? '' : 'sm:col-span-2'">
                    <label class="label">Quantity <span class="normal-case" x-show="form.lot_size > 1">(units)</span></label>
                    <input x-ref="qty" type="number" min="0" step="any" x-model="form.quantity" inputmode="decimal" class="input num" :class="err('quantity') && 'border-red-400'">
                    <p class="field-error" x-show="err('quantity')" x-text="err('quantity')"></p>
                </div>
                <div>
                    <label class="label">Entry price</label>
                    <input x-ref="entry" type="number" min="0" step="any" x-model="form.entry_price" inputmode="decimal" class="input num" :class="err('entry_price') && 'border-red-400'">
                    <p class="field-error" x-show="err('entry_price')" x-text="err('entry_price')"></p>
                </div>
                <div>
                    <label class="label">Entry time</label>
                    <input type="datetime-local" x-model="form.entry_at" class="input px-2 text-xs" :class="err('entry_at') && 'border-red-400'">
                </div>
            </div>

            {{-- 4. Exit --}}
            <div class="rounded-2xl border border-slate-200 p-3 dark:border-white/10">
                <div class="flex items-center gap-2">
                    <div class="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-semibold dark:bg-white/5">
                        <button type="button" @click="setClosed(false)" class="rounded-lg px-3 py-1.5" :class="!closed ? 'bg-white shadow dark:bg-ink-600' : 't-muted'">Still open</button>
                        <button type="button" @click="setClosed(true)" class="rounded-lg px-3 py-1.5" :class="closed ? 'bg-white shadow dark:bg-ink-600' : 't-muted'">Closed</button>
                    </div>
                    <span class="text-xs t-muted" x-show="!closed">You can close it later from the list with one tap.</span>
                </div>
                <div x-show="closed" class="mt-3 grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">Exit price</label>
                        <input x-ref="exit" type="number" min="0" step="any" x-model="form.exit_price" inputmode="decimal" class="input num" :class="err('exit_price') && 'border-red-400'">
                        <p class="field-error" x-show="err('exit_price')" x-text="err('exit_price')"></p>
                    </div>
                    <div>
                        <label class="label">Exit time</label>
                        <div class="flex gap-1">
                            <input type="datetime-local" x-model="form.exit_at" class="input px-2 text-xs" :class="err('exit_at') && 'border-red-400'">
                            <button type="button" @click="form.exit_at = (new Date(Date.now() - new Date().getTimezoneOffset() * 60000)).toISOString().slice(0, 16)" class="btn-ghost btn-sm">Now</button>
                        </div>
                        <p class="field-error" x-show="err('exit_at')" x-text="err('exit_at')"></p>
                    </div>
                </div>
            </div>

            {{-- 5. Risk --}}
            <div class="grid grid-cols-3 gap-3">
                <div><label class="label">Stop-loss <span class="normal-case t-muted">(opt.)</span></label><input type="number" min="0" step="any" x-model="form.stop_loss" inputmode="decimal" class="input num"></div>
                <div><label class="label">Target <span class="normal-case t-muted">(opt.)</span></label><input type="number" min="0" step="any" x-model="form.target" inputmode="decimal" class="input num"></div>
                <div><label class="label">Charges ₹</label><input type="number" min="0" step="any" x-model="form.charges" placeholder="0" inputmode="decimal" class="input num"></div>
            </div>
            <p x-show="slWarning" class="-mt-3 text-xs text-amber-600" x-text="slWarning"></p>

            {{-- Live result --}}
            <div class="grid grid-cols-2 gap-2 rounded-2xl bg-slate-50 p-3 text-center dark:bg-white/5 sm:grid-cols-4">
                <div><p class="text-[11px] t-muted">Net P&amp;L</p><p class="num text-lg font-bold" :class="tone(net)" x-text="net === null ? '—' : (net > 0 ? '+' : '') + '₹' + fmt(net, 0)"></p></div>
                <div><p class="text-[11px] t-muted">R multiple</p><p class="num text-lg font-bold" :class="tone(rMultiple)" x-text="rMultiple === null ? '—' : (rMultiple > 0 ? '+' : '') + fmt(rMultiple, 2) + 'R'"></p></div>
                <div><p class="text-[11px] t-muted">Planned R:R</p><p class="num text-lg font-bold" x-text="plannedRR === null ? '—' : '1 : ' + fmt(plannedRR, 2)"></p></div>
                <div><p class="text-[11px] t-muted">Risk at SL</p><p class="num text-lg font-bold" x-text="riskAmt === null ? '—' : '₹' + fmt(riskAmt, 0)"></p></div>
            </div>

            {{-- 6. Strategy --}}
            <div>
                <label class="label">Strategy</label>
                <div class="flex gap-2" x-show="!addingStrategy">
                    <select x-model="form.strategy_id" class="input">
                        <option value="">— None —</option>
                        <optgroup label="Standard">
                            <template x-for="s in strategies.filter(s => !s.mine)" :key="s.id"><option :value="s.id" x-text="s.name" :selected="String(s.id) === String(form.strategy_id)"></option></template>
                        </optgroup>
                        <optgroup label="My strategies">
                            <template x-for="s in strategies.filter(s => s.mine)" :key="s.id"><option :value="s.id" x-text="s.name" :selected="String(s.id) === String(form.strategy_id)"></option></template>
                        </optgroup>
                    </select>
                    <button type="button" @click="addingStrategy = true; $nextTick(() => $refs.ns.focus())" class="btn-ghost whitespace-nowrap"><x-icon name="plus" class="h-4 w-4"/> My own</button>
                </div>
                <div class="flex gap-2" x-show="addingStrategy" x-cloak>
                    <input x-ref="ns" x-model="newStrategy" @keydown.enter.prevent="addStrategy()" @keydown.escape.stop="addingStrategy = false" maxlength="80" placeholder="e.g. 9:20 straddle" class="input">
                    <button type="button" @click="addStrategy()" class="btn-primary">Add</button>
                    <button type="button" @click="addingStrategy = false" class="btn-ghost">Cancel</button>
                </div>
            </div>

            {{-- 7. Screenshots --}}
            <div>
                <label class="label">Screenshots <span class="normal-case t-muted" x-text="'(' + shotCount + '/' + {{ $options['maxShots'] }} + ')'"></span></label>
                <div class="flex flex-wrap gap-2">
                    <template x-for="s in form.screenshots" :key="'e' + s.index">
                        <div class="group relative h-20 w-28 overflow-hidden rounded-lg border border-slate-200 dark:border-white/10">
                            <a :href="s.url" target="_blank"><img :src="s.url" class="h-full w-full object-cover" alt="Trade screenshot"></a>
                            <button type="button" @click="removeExisting(s)" class="absolute right-1 top-1 hidden rounded bg-black/60 p-0.5 text-white group-hover:block" aria-label="Delete"><x-icon name="close" class="h-3.5 w-3.5"/></button>
                        </div>
                    </template>
                    <template x-for="(f, i) in files" :key="f.url">
                        <div class="group relative h-20 w-28 overflow-hidden rounded-lg border-2 border-brand-400">
                            <img :src="f.url" class="h-full w-full object-cover" alt="New screenshot">
                            <button type="button" @click="removeFile(i)" class="absolute right-1 top-1 rounded bg-black/60 p-0.5 text-white" aria-label="Remove"><x-icon name="close" class="h-3.5 w-3.5"/></button>
                        </div>
                    </template>
                    <label x-show="shotCount < {{ $options['maxShots'] }}" class="flex h-20 min-w-[7rem] flex-1 cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 text-xs t-muted hover:border-brand-400 hover:text-brand-600 dark:border-white/15">
                        <x-icon name="upload" class="h-5 w-5"/>
                        <span>Click, drop or <strong>Ctrl+V</strong> paste</span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" multiple class="sr-only" @change="addFiles($event.target.files); $event.target.value = ''">
                    </label>
                </div>
                <p class="field-error" x-show="err('screenshots') || err('screenshots.0')" x-text="err('screenshots') || err('screenshots.0')"></p>
            </div>

            {{-- 8. Review & psychology --}}
            <div class="rounded-2xl border border-slate-200 dark:border-white/10">
                <button type="button" @click="more = !more" class="flex w-full items-center justify-between px-4 py-3 text-sm font-semibold">
                    <span>Thoughts, emotions &amp; lessons <span class="font-normal t-muted">— fill now or after the session</span></span>
                    <span x-text="more ? '−' : '+'" class="text-lg"></span>
                </button>
                <div x-show="more" x-transition class="space-y-4 border-t border-slate-100 px-4 py-4 dark:border-white/5">
                    <div>
                        <label class="label">How did you feel?</label>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($options['emotions'] as $k => $l)
                                <button type="button" @click="form.emotion = form.emotion === '{{ $k }}' ? '' : '{{ $k }}'" class="rounded-full border px-3 py-1 text-xs font-semibold"
                                        :class="form.emotion === '{{ $k }}' ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-200 t-muted dark:border-white/10'">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="label">Confidence before entry</label>
                            <div class="flex gap-1">
                                <template x-for="n in 5" :key="'c'+n"><button type="button" @click="form.confidence = form.confidence === n ? null : n" class="h-8 w-8 rounded-lg border text-sm font-bold"
                                    :class="form.confidence >= n ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-200 t-muted dark:border-white/10'" x-text="n"></button></template>
                            </div>
                        </div>
                        <div>
                            <label class="label">Execution quality</label>
                            <div class="flex gap-0.5 text-2xl leading-none">
                                <template x-for="n in 5" :key="'r'+n"><button type="button" @click="form.execution_rating = form.execution_rating === n ? null : n" :class="form.execution_rating >= n ? 'text-amber-400' : 'text-slate-300 dark:text-slate-600'" :aria-label="n + ' stars'">★</button></template>
                            </div>
                        </div>
                        <div>
                            <label class="label">Followed your plan?</label>
                            <div class="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-semibold dark:bg-white/5">
                                <button type="button" @click="form.followed_plan = form.followed_plan === true ? null : true" class="rounded-lg px-3 py-1.5" :class="form.followed_plan === true ? 'bg-brand-600 text-white' : 't-muted'">Yes</button>
                                <button type="button" @click="form.followed_plan = form.followed_plan === false ? null : false" class="rounded-lg px-3 py-1.5" :class="form.followed_plan === false ? 'bg-red-600 text-white' : 't-muted'">No</button>
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="label">Mistakes (tap all that apply)</label>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($options['mistakes'] as $k => $l)
                                <button type="button" @click="toggleMistake('{{ $k }}')" class="rounded-full border px-3 py-1 text-xs font-semibold"
                                        :class="(form.mistakes || []).includes('{{ $k }}') ? 'border-red-600 bg-red-600 text-white' : 'border-slate-200 t-muted dark:border-white/10'">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <label class="label" for="j-thoughts">Thoughts — why you took it &amp; what went through your mind</label>
                        <textarea id="j-thoughts" x-model="form.thoughts" rows="4" maxlength="10000" class="input" placeholder="Setup, reason for entry, what you saw on the chart / OI, how you felt while in the trade…"></textarea>
                    </div>
                    <div>
                        <label class="label" for="j-lessons">Lesson learned / execution review</label>
                        <textarea id="j-lessons" x-model="form.lessons" rows="3" maxlength="10000" class="input" placeholder="What would you repeat? What will you do differently next time?"></textarea>
                    </div>
                </div>
            </div>

            {{-- 9. AI review (saved trades) --}}
            <div x-show="form.id" class="rounded-2xl border border-brand-200 bg-brand-50/60 p-4 dark:border-brand-500/30 dark:bg-brand-500/5">
                <div class="flex items-center justify-between gap-3">
                    <p class="flex items-center gap-2 text-sm font-semibold"><x-icon name="sparkles" class="h-4 w-4 text-brand-600"/> AI coach review</p>
                    <button type="button" @click="aiReview()" :disabled="aiBusy" class="btn-primary btn-sm" x-text="aiBusy ? 'Reviewing…' : (form.ai_review ? 'Review again' : 'Review this trade')"></button>
                </div>
                <div x-show="form.ai_review" class="prose-chat mt-3 text-sm leading-relaxed" x-html="form.ai_review ? md(form.ai_review) : ''"></div>
                <p x-show="!form.ai_review" class="mt-2 text-xs t-muted">Save your thoughts &amp; lessons first for a better review.</p>
            </div>
        </div>

        {{-- Footer --}}
        <div class="border-t border-slate-100 px-5 py-3 dark:border-white/5">
            <p x-show="message" class="mb-2 text-xs" :class="message.startsWith('✓') ? 't-up' : 'text-red-600'" x-text="message"></p>
            <div class="flex items-center gap-2">
                <button type="button" @click="close()" class="btn-ghost">Cancel</button>
                <button type="button" x-show="!form.id" @click="save(true)" :disabled="saving" class="btn-ghost ml-auto">Save &amp; add another</button>
                <button type="button" @click="save(false)" :disabled="saving" class="btn-primary px-6" :class="form.id ? 'ml-auto' : ''">
                    <span x-text="saving ? 'Saving…' : (form.id ? 'Save changes' : 'Save trade')"></span>
                </button>
            </div>
        </div>
    </div>
</div>

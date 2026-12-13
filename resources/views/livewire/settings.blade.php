<div class="page-root">
    <x-topbar.standard />

    <main class="app-body app-body-roomy" id="content">
        <form wire:submit="save" novalidate>
            <div class="page-head">
                <div>
                    <h1>Settings</h1>
                    <div class="page-meta">Apply to every site. Each site's alert times and stock check interval are on Low stock.</div>
                </div>
                <div class="page-actions">
                    <button class="button button-ghost" type="button" wire:click="resetDefaults">Fill in defaults</button>
                    <button class="button button-primary" type="submit" data-save-shortcut wire:loading.attr="disabled" wire:target="save">Save settings</button>
                </div>
            </div>

            @if ($errors->any())
                <div class="callout callout-warn section-gap" role="alert">
                    <x-icon name="low-stock" />
                    <div>
                        <div class="callout-title">Check {{ $errors->count() === 1 ? 'one setting' : $errors->count().' settings' }} before saving</div>
                        <div class="callout-text">{{ $errors->first() }}</div>
                    </div>
                </div>
            @endif

            <div class="settings-grid">
                <section class="settings-panel" aria-labelledby="settings-stock">
                    <h2 class="section-title" id="settings-stock">Stock controls</h2>
                    <fieldset class="settings-group">
                        <legend class="eyebrow">Moving stock</legend>
                        <label class="radio"><input type="checkbox" wire:model="values.move_requires_ticket"><span class="radio-dot rules-box"></span>Ask for a ticket ID</label>
                        <label class="radio"><input type="checkbox" wire:model="values.move_requires_reason"><span class="radio-dot rules-box"></span>Ask why it is moving</label>
                    </fieldset>
                    <fieldset class="settings-group">
                        <legend class="eyebrow">Check in and check out</legend>
                        <label class="radio"><input type="checkbox" wire:model="values.check_in_requires_reference"><span class="radio-dot rules-box"></span>Require where stock came from on check in</label>
                        <label class="radio"><input type="checkbox" wire:model="values.check_out_requires_reference"><span class="radio-dot rules-box"></span>Require what stock is for on check out</label>
                    </fieldset>
                    <p class="field-hint">Only admins can undo a movement, and they are asked to confirm first.</p>
                </section>

                <section class="settings-panel" aria-labelledby="settings-items">
                    <h2 class="section-title" id="settings-items">Items</h2>
                    <div class="field">
                        <label for="sku-prefix">SKU prefix</label>
                        <input class="input mono settings-short" id="sku-prefix" wire:model="values.sku_prefix" autocomplete="off" aria-describedby="sku-prefix-hint @error('values.sku_prefix') values-sku_prefix-error @enderror" @error('values.sku_prefix') aria-invalid="true" @enderror>
                        <div class="field-hint" id="sku-prefix-hint">Items saved without a SKU get this and the next number. Next one now: <span class="mono nowrap">{{ $nextSku }}</span>. Existing SKUs keep theirs.</div>
                        <x-field-error for="values.sku_prefix" />
                    </div>
                    <div class="field">
                        <label for="default-low">Low stock level for new items</label>
                        <input class="input settings-short" id="default-low" type="number" min="0" inputmode="numeric" wire:model="values.default_low_stock_at" @error('values.default_low_stock_at') aria-invalid="true" aria-describedby="values-default_low_stock_at-error" @enderror>
                        <x-field-error for="values.default_low_stock_at" />
                    </div>
                    <div class="field">
                        <label for="page-size">Rows per page</label>
                        <select class="input settings-short" id="page-size" wire:model="values.page_size" aria-describedby="page-size-hint">
                            @foreach ([10, 25, 50, 100] as $size)
                                <option value="{{ $size }}">{{ $size }}</option>
                            @endforeach
                        </select>
                        <div class="field-hint" id="page-size-hint">On Items and the Movement Log.</div>
                    </div>
                    <div class="field">
                        <label for="draft-days">Keep unsaved drafts for</label>
                        <div class="row settings-unit">
                            <input class="input settings-short" id="draft-days" type="number" min="1" max="90" inputmode="numeric" wire:model="values.draft_days" @error('values.draft_days') aria-invalid="true" aria-describedby="values-draft_days-error" @enderror>
                            <span class="text-muted">days</span>
                        </div>
                        <x-field-error for="values.draft_days" />
                    </div>
                </section>

                <section class="settings-panel" aria-labelledby="settings-email">
                    <h2 class="section-title" id="settings-email">Email</h2>
                    <div class="field">
                        <label for="mail-from">Sender name</label>
                        <input class="input" id="mail-from" wire:model="values.mail_from_name" autocomplete="off" @error('values.mail_from_name') aria-invalid="true" aria-describedby="values-mail_from_name-error" @enderror>
                        <x-field-error for="values.mail_from_name" />
                    </div>
                    <div class="field">
                        <label for="mail-reply">Reply-to address <span class="text-faint">optional</span></label>
                        <input class="input" id="mail-reply" type="email" wire:model="values.mail_reply_to" autocomplete="off" aria-describedby="mail-reply-hint @error('values.mail_reply_to') values-mail_reply_to-error @enderror" @error('values.mail_reply_to') aria-invalid="true" @enderror>
                        <div class="field-hint" id="mail-reply-hint">Where replies to StockR emails go.</div>
                        <x-field-error for="values.mail_reply_to" />
                    </div>
                    <div class="field">
                        <label for="mail-footer">Footer text <span class="text-faint">optional</span></label>
                        <textarea class="input" id="mail-footer" rows="2" wire:model="values.mail_footer" aria-describedby="mail-footer-hint @error('values.mail_footer') values-mail_footer-error @enderror" @error('values.mail_footer') aria-invalid="true" @enderror></textarea>
                        <div class="field-hint" id="mail-footer-hint">Shown at the bottom of every email, for example who to contact.</div>
                        <x-field-error for="values.mail_footer" />
                    </div>
                    <fieldset class="settings-group">
                        <legend class="eyebrow">Send</legend>
                        <label class="radio"><input type="checkbox" wire:model="values.alerts_enabled"><span class="radio-dot rules-box"></span>Out of stock alerts</label>
                        <label class="radio"><input type="checkbox" wire:model="values.digests_enabled"><span class="radio-dot rules-box"></span>Daily summaries</label>
                    </fieldset>
                    <div class="field">
                        <label for="invite-days">Invite links last</label>
                        <div class="row settings-unit">
                            <input class="input settings-short" id="invite-days" type="number" min="1" max="30" inputmode="numeric" wire:model="values.invite_days" @error('values.invite_days') aria-invalid="true" aria-describedby="values-invite_days-error" @enderror>
                            <span class="text-muted">days</span>
                        </div>
                        <x-field-error for="values.invite_days" />
                    </div>
                </section>

                <section class="settings-panel" aria-labelledby="settings-server">
                    <h2 class="section-title" id="settings-server">Set on the server</h2>
                    <p class="text-muted settings-copy">These come with the installed release and its <span class="mono">.env</span> file, so they change with a deploy rather than here.</p>
                    <div class="spec">
                        <div class="spec-row"><span>StockR version</span><span class="mono">{{ config('stockr.version') }}</span></div>
                        <div class="spec-row"><span>Barcodes and scanning</span><span>{{ $barcodes ? 'On' : 'Off' }} <span class="mono text-dim">STOCKR_BARCODES</span></span></div>
                        <div class="spec-row"><span>Tags</span><span>{{ $tags ? 'On' : 'Off' }} <span class="mono text-dim">STOCKR_TAGS</span></span></div>
                        <div class="spec-row"><span>Sign-in</span><span>{{ \App\Auth\AuthMode::ldap() ? 'Directory (LDAP)' : 'StockR accounts' }} <span class="mono text-dim">STOCKR_AUTH</span></span></div>
                    </div>
                </section>
            </div>
        </form>
    </main>
</div>

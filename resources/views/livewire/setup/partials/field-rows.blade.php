{{-- An ordered field list: loose fields and, on item types, whole groups. Drag or use the arrows to reorder. --}}
<ol class="field-list" wire:sort="reorder">
    @foreach ($entries as $entry)
        @php($isGroup = $entry instanceof \App\Models\ItemTypeField && $entry->isGroup())
        <li @class(['field-row', 'field-row-group' => $isGroup]) wire:sort:item="{{ $entry->id }}" wire:key="entry-{{ $entry->id }}">
            <span class="field-handle" wire:sort:handle aria-hidden="true" title="Drag to reorder">⠿</span>
            <div class="grow">
                @if ($isGroup)
                    <div class="field-row-label">
                        <span class="tag tag-outline">Group</span>
                        {{ $entry->group->name }}
                    </div>
                    <div class="part-sub">
                        {{ $entry->group->fieldList->count() }} {{ Str::plural('field', $entry->group->fieldList->count()) }}:
                        {{ $entry->group->fieldList->map(fn ($member) => $member->label())->join(', ') ?: 'none yet' }}
                    </div>
                @else
                    <div class="field-row-label">
                        {{ $entry->label() }}
                        @if ($entry->mandatory)<span class="tag tag-accent">Required</span>@endif
                        @if ($entry->unique_per_type)<span class="tag tag-outline">Unique</span>@endif
                    </div>
                    <div class="part-sub">
                        {{ $entry->field->typeSummary() }}
                        @if ($entry->label_override) · library label "{{ $entry->field->label }}"@endif
                        @if ($entry->hidden_if_empty) · hidden when empty @endif
                    </div>
                    @if ($summary = $entry->conditionSummary())
                        <div class="part-sub text-accent">{{ $summary }}</div>
                    @endif
                @endif
            </div>
            <div class="field-row-actions">
                @php($name = $isGroup ? $entry->group->name.' group' : $entry->label())
                <button class="button button-quiet button-icon" type="button" wire:click="move({{ $entry->id }}, -1)" @disabled($loop->first) aria-label="Move {{ $name }} up">↑</button>
                <button class="button button-quiet button-icon" type="button" wire:click="move({{ $entry->id }}, 1)" @disabled($loop->last) aria-label="Move {{ $name }} down">↓</button>
                @if ($isGroup)
                    <a class="button button-ghost button-small" href="{{ route('setup.groups', ['group' => $entry->field_group_id]) }}">Edit group</a>
                @else
                    <button class="button button-ghost button-small" type="button" wire:click="editEntry({{ $entry->id }})">Rules</button>
                @endif
                <button class="button button-quiet button-small" type="button" wire:click="removeEntry({{ $entry->id }})" data-confirm-title="Remove {{ $name }}?" data-confirm-action="Remove field" data-confirm-tone="danger" wire:confirm="Remove {{ $name }} from {{ $ownerName }}?">Remove</button>
            </div>
        </li>
    @endforeach
</ol>

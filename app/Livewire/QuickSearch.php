<?php

namespace App\Livewire;

use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Item;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The top bar search: the best few parts appear while you type, each with
 * what is in stock at your site. Enter without choosing one opens the full
 * Items list for the same words.
 */
class QuickSearch extends Component
{
    use UsesWorkingSite;

    public string $term = '';

    #[Computed]
    public function results(): Collection
    {
        return Item::topMatches($this->term, 6, fn ($query) => $query
            ->with(['photos', 'stockLevels' => fn ($levels) => $levels->where('site_id', $this->site->id)->with('shelf', 'container')]));
    }

    public function render()
    {
        return view('livewire.quick-search');
    }
}

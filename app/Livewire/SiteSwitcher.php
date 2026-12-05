<?php

namespace App\Livewire;

use App\Models\Site;
use Livewire\Component;

class SiteSwitcher extends Component
{
    public function switchTo(int $siteId): void
    {
        $user = auth()->user();
        $site = Site::findOrFail($siteId);

        abort_unless($user->canAccessSite($site), 403);

        $user->forceFill(['current_site_id' => $site->id])->save();

        $this->redirect(url()->previous() ?: route('dashboard'), navigate: false);
    }

    public function render()
    {
        $user = auth()->user();

        return view('livewire.site-switcher', [
            'current' => $user->workingSite(),
            'sites' => $user->accessibleSites(),
        ]);
    }
}

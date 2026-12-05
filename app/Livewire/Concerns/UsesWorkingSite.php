<?php

namespace App\Livewire\Concerns;

use App\Models\Site;
use Livewire\Attributes\Computed;

trait UsesWorkingSite
{
    #[Computed]
    public function site(): Site
    {
        return auth()->user()->workingSite()
            ?? abort(403, 'Your account is not assigned to a site yet. Ask an admin to add you to one.');
    }
}

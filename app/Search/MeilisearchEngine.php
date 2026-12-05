<?php

namespace App\Search;

use Laravel\Scout\Engines\MeilisearchEngine as ScoutMeilisearchEngine;
use Throwable;

/**
 * Scout's Meilisearch engine, except that an unreachable search server never
 * stops a part from saving. The failure is reported and `scout:import`
 * brings the index back in line once the server is up.
 */
class MeilisearchEngine extends ScoutMeilisearchEngine
{
    public function update($models)
    {
        try {
            parent::update($models);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function delete($models)
    {
        try {
            parent::delete($models);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

<?php

namespace App\Support;

/**
 * Problems found during a request that did not stop it, such as an alert
 * email that could not be sent after stock was saved. Components using
 * ReportsFailures show each one as an error toast, so nothing fails quietly.
 */
class Problems
{
    /** @var list<string> */
    private array $messages = [];

    public function add(string $message): void
    {
        if (! in_array($message, $this->messages, true)) {
            $this->messages[] = $message;
        }
    }

    /** @return list<string> */
    public function pull(): array
    {
        [$messages, $this->messages] = [$this->messages, []];

        return $messages;
    }
}

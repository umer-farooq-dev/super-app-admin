<?php

namespace App\Services\Marketing;

use App\Models\Newsletter;
use App\Services\BaseService;

class NewsletterService extends BaseService
{
    public function create(array $payload): Newsletter
    {
        return Newsletter::create(['email' => $payload['email']]);
    }

    /** How many subscriptions exist for an email. */
    public function countByEmail($email)
    {
        return Newsletter::where('email', $email)->count();
    }

    /** Saves a subscription from the submitted fields as given. */
    public function createFromInput($input)
    {
        return Newsletter::create($input);
    }
}

<?php

declare(strict_types=1);

namespace Marktic\Credentials\Bundle\Modules\Admin\Controllers\Behaviours;

use Bytic\Session\Utility\Session;

trait HasCredentialsParentSiblingsTrait
{
    /**
     * Return only destinations the current user is allowed to move credentials to.
     * Override this in both the parent and submission controllers.
     */
    protected function getCredentialsParentSiblings($parent): iterable
    {
        return [];
    }

    protected function credentialsMoveToken(): string
    {
        $session = Session::session();
        $token = $session->get('_credentials_move_nonce');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set('_credentials_move_nonce', $token);
        }

        return $token;
    }
}

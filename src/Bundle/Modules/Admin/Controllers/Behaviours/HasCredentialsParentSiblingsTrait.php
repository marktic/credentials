<?php

declare(strict_types=1);

namespace Marktic\Credentials\Bundle\Modules\Admin\Controllers\Behaviours;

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
        $session = $this->getRequest()->getSession();
        $token = $session->get('_credentials_move_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set('_credentials_move_token', $token);
        }

        return $token;
    }
}

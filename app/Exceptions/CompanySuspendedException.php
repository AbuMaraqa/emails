<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A 403 for someone whose company is deactivated or archived. The error page shows the message
 * (bootstrap/app.php), next to its sign-out button.
 */
class CompanySuspendedException extends AccessDeniedHttpException
{
    public function __construct()
    {
        parent::__construct(__('Your company is suspended, so its pages cannot be opened. Contact the platform administrator.'));
    }
}

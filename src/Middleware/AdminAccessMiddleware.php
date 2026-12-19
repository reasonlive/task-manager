<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\Http\BaseController;
use App\Core\Http\MiddlewareInterface;

class AdminAccessMiddleware implements MiddlewareInterface
{
    public function preInstallController(BaseController $controller): void
    {
        $session = $controller->getSession();

        if ($controller->admin && !$session->hasRole('ADMIN')) {
            $controller->getResponse()->redirect('/login');
        }

        if ($session->getCurrentUser()) {
            $controller->setUser($session->getCurrentUser());
        }
    }
}
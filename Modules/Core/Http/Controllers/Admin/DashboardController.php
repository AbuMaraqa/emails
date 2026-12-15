<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * The admin home. The real dashboard (counts from the database) comes with the Mail and
     * Signature modules; until then it only greets the user, with no placeholder numbers.
     */
    public function __invoke(): Response
    {
        return Inertia::render('Core/Home/Index');
    }
}

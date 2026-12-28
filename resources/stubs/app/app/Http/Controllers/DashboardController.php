<?php

declare(strict_types=1);

namespace {{namespace}}Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Dashboard');
    }
}

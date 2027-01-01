<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Services\GreetingService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $svc = new DashboardService($user);

        $breakdown = $svc->breakdown();

        return view('dashboard', [
            'totals' => $svc->totals(),
            'breakdown' => $breakdown,
            'attention' => $svc->attention(),
            'officeCards' => $svc->presidentOffice(),
            'health' => $svc->health($breakdown),
            'office' => $svc->officeToday(),
            'myTasks' => $svc->myTasks(),
            'birthdays' => $user->canView('greetings') ? (new GreetingService($user))->upcoming(0) : collect(),
        ]);
    }
}

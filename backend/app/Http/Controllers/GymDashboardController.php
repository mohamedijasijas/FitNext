<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Services\GymDashboardService;
use Illuminate\Http\Request;

class GymDashboardController
{
    public function __construct(private GymDashboardService $dashboard) {}
    public function member(Request $request, Gym $gym)
    {
        return response()->json(['data' => $this->dashboard->member($gym, $request->user())]);
    }
    public function staff(Request $request, Gym $gym)
    {
        return response()->json(['data' => $this->dashboard->staff($gym, $request->user())]);
    }
}

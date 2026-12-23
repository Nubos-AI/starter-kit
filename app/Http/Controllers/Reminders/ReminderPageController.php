<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reminders;

use App\Http\Controllers\Abstracts\Controller;
use App\Models\ReminderTask;
use Inertia\Inertia;
use Inertia\Response;

class ReminderPageController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', ReminderTask::class);

        return Inertia::render('reminders/MyReminders');
    }
}

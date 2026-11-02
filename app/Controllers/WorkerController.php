<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\WorkerRunService;

class WorkerController extends Controller
{
    public function index(Request $request): void
    {
        $data = (new WorkerRunService(app()->db()))->dashboard(100);

        $this->render('admin/workers', [
            'title' => 'Theo dõi worker',
            'workerMonitoringAvailable' => $data['available'],
            'workerSummary' => $data['summary'],
            'workerRuns' => $data['runs'],
        ]);
    }
}

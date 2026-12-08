<?php

namespace App\Modules\Academy\Controllers\Enrollments;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Services\Shared\AcademyPageDataService;
use Inertia\Inertia;
use Inertia\Response;

class EnrollmentManagementPageController extends Controller
{
    /** Load only the branch-scoped choices needed by the enrollment workspace. */
    public function index(AcademyPageDataService $pages): Response
    {
        return Inertia::render('academy/enrollments', $pages->enrollmentPageData());
    }
}

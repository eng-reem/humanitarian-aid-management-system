<?php

namespace App\Modules\Feedback\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Feedback\Actions\RegisterFeedbackCase;
use App\Modules\Feedback\Http\Controllers\FeedbackController;
use App\Modules\Feedback\Http\Requests\FeedbackRequest;
use Illuminate\Http\JsonResponse;

/**
 * Intake only (BR-CFM-8): a hotline or WhatsApp system can log cases,
 * but tokens can never read cases back. The answer is the reference to give the caller.
 */
class FeedbackApiController extends Controller
{
    public function store(FeedbackRequest $request, RegisterFeedbackCase $action): JsonResponse
    {
        $data = $request->validated();
        $data['project_id'] = FeedbackController::projectId($request);
        $case = $action->handle($data, $request->user());

        return response()->json(['data' => [
            'id' => $case->ulid,
            'reference' => $case->reference,
            'status' => $case->status->value,
            'acknowledge_due_at' => $case->acknowledge_due_at->toIso8601String(),
        ]], 201);
    }
}

<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\ExerciseClassificationController;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\FitnessMetricsController;
use App\Http\Controllers\Api\GrowthReportController;
use App\Http\Controllers\Api\GymJoinController;
use App\Http\Controllers\Api\JoinPromptDismissalController;
use App\Http\Controllers\Api\MuscleGroupController;
use App\Http\Controllers\Api\NotificationSettingsController;
use App\Http\Controllers\Api\NutritionController;
use App\Http\Controllers\Api\OnboardingController;
use App\Http\Controllers\Api\PartnerController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublicStationController;
use App\Http\Controllers\Api\SocialAuthController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WorkoutGeneratorController;
use App\Http\Controllers\Api\WorkoutPlannerController;
use App\Http\Controllers\Api\WorkoutSessionController;
use App\Http\Controllers\Api\WorkoutTemplateController;
use Illuminate\Support\Facades\Route;

// Public authentication endpoints
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/auth/social', [SocialAuthController::class, 'authenticate'])
    ->middleware('throttle:10,1');
Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword'])
    ->middleware('throttle:6,1');
Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
    ->middleware('throttle:6,1');

Route::get('/partners', [PartnerController::class, 'activeList'])
    ->middleware('throttle:30,1');

Route::get('/partners/{partner}/branding', [PartnerController::class, 'branding'])
    ->middleware('throttle:6,1');

// Public QR station pages (ADR-0005): anonymous scanners on gym floors.
Route::get('/public/stations/{code}', [PublicStationController::class, 'show'])
    ->middleware('throttle:60,1');
Route::get('/public/stations/{code}/exercises/{exerciseId}', [PublicStationController::class, 'showExercise'])
    ->whereNumber('exerciseId')
    ->middleware('throttle:60,1');
// Event recording is throttled above the reads: one page visit can emit a
// scan, an exercise open and a CTA click in quick succession.
Route::post('/public/stations/{code}/events', [PublicStationController::class, 'recordEvent'])
    ->middleware('throttle:120,1');

// Public webhooks (signature-verified)
Route::webhooks('webhooks/revenuecat', 'revenuecat')
    ->middleware('throttle:60,1');

// The weekly growth report's numbers: counts only, behind its own token
Route::get('/growth/weekly', [GrowthReportController::class, 'weekly'])
    ->middleware('throttle:10,1');

// Protected endpoints
Route::middleware('auth:sanctum')->name('api.')->group(function () {
    // Auth endpoints — no subscription required
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')
        ->name('api.verification.send');

    // User endpoints — no subscription required (app reads these to determine access)
    Route::get('/user', [UserController::class, 'show']);
    Route::delete('/user', [UserController::class, 'destroy']);

    // Subscription sync — no subscription required: it is how a user blocked
    // by a late webhook gets their paid access recorded. Throttled per user.
    Route::post('/subscription/sync', [SubscriptionController::class, 'sync'])
        ->middleware('throttle:10,1');

    // Nearby Partners for the Join Prompt — no subscription required: the
    // eligible audience is exactly the House Partner customers WITHOUT one.
    // Eligibility is decided inside, never trusted to the client (issue #88).
    Route::get('/partners/nearby', [PartnerController::class, 'nearby'])
        ->middleware('throttle:30,1');

    // Join Prompt dismissals — no subscription required for the same reason:
    // "Not interested" declines forever, "Maybe later" snoozes 24h (issue #89).
    Route::post('/join-prompt/dismissals', [JoinPromptDismissalController::class, 'store'])
        ->middleware('throttle:30,1');

    // Gym Join — no subscription required: the audience is exactly the
    // unsubscribed House Partner customers accepting a Join Prompt. One-way
    // per ADR 0006: House → Partner only, and no leave-gym endpoint exists.
    Route::post('/me/partner', [GymJoinController::class, 'store'])
        ->middleware('throttle:10,1');

    // Onboarding — no subscription required (happens before paywall)
    Route::post('/onboarding/complete', [OnboardingController::class, 'complete']);

    // Profile — no subscription required: onboarding saves it (PUT /profile)
    // before the paywall, and it is the user's own account data
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::delete('/profile/photo', [ProfileController::class, 'deletePhoto']);

    // Devices — no subscription required: the calling session registers itself
    // for push (ADR-0003) and can reach the push switch from the paywall
    Route::put('/devices', [DeviceController::class, 'register']);
    Route::patch('/notification-settings', [NotificationSettingsController::class, 'update']);

    // Everything below requires an active subscription
    Route::middleware(\App\Http\Middleware\RequiresSubscription::class)->group(function () {

        // Fitness metrics
        Route::get('/user/fitness-metrics', [FitnessMetricsController::class, 'index']);

        // Nutrition (issue #160): a one-time login link to Deficit for a member
        // who taps Nutrition. Throttled per user: each call asks Deficit.
        Route::post('/nutrition/open', [NutritionController::class, 'open'])
            ->middleware('throttle:10,1');

        // Exercises CRUD
        Route::apiResource('exercises', ExerciseController::class);
        Route::get('/exercises/{exercise}/history', [ExerciseController::class, 'history']);

        // Muscle Groups (read-only)
        Route::get('/muscle-groups', [MuscleGroupController::class, 'index']);
        Route::get('/muscle-groups/{muscleGroup}', [MuscleGroupController::class, 'show']);

        // Categories (read-only)
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/categories/{category}', [CategoryController::class, 'show']);

        // Exercise Classification Lookup Tables (read-only)
        Route::get('/movement-patterns', [ExerciseClassificationController::class, 'movementPatterns']);
        Route::get('/target-regions', [ExerciseClassificationController::class, 'targetRegions']);
        Route::get('/equipment-types', [ExerciseClassificationController::class, 'equipmentTypes']);
        Route::get('/angles', [ExerciseClassificationController::class, 'angles']);

        Route::prefix('plans')->group(function () {
            Route::get('/', [PlanController::class, 'index']);
            Route::post('/', [PlanController::class, 'store']);
            Route::post('/regenerate', [PlanController::class, 'regenerate']);
            Route::get('/{plan}', [PlanController::class, 'show']);
            Route::put('/{plan}', [PlanController::class, 'update']);
            Route::delete('/{plan}', [PlanController::class, 'destroy']);
        });

        // Custom Plans API - User can create/manage their own
        Route::prefix('custom-plans')->group(function () {
            Route::get('/', [PlanController::class, 'customPlansIndex']);
            Route::post('/', [PlanController::class, 'customPlansStore']);
            Route::get('/{customPlan}', [PlanController::class, 'customPlansShow']);
            Route::put('/{customPlan}', [PlanController::class, 'customPlansUpdate']);
            Route::delete('/{customPlan}', [PlanController::class, 'customPlansDestroy']);
        });

        // Programs API - User clones from partner library
        Route::prefix('programs')->group(function () {
            Route::get('/', [PlanController::class, 'programsIndex']);
            Route::get('/library', [PlanController::class, 'programsLibrary']);
            Route::get('/active', [PlanController::class, 'activeProgram']);
            Route::get('/{program}', [PlanController::class, 'programsShow']);
            Route::patch('/{program}', [PlanController::class, 'programsUpdate']);
            Route::delete('/{program}', [PlanController::class, 'programsDestroy']);
            Route::post('/{program}/clone', [PlanController::class, 'programsClone']);
            Route::get('/{program}/next-workout', [PlanController::class, 'programsNextWorkout']);
        });

        // Routines API - Partner-provided browsable repeatable workouts
        Route::prefix('routines')->group(function () {
            Route::get('/', [PlanController::class, 'routinesIndex']);
            Route::get('/{routine}', [PlanController::class, 'routinesShow']);
        });

        // Workout Templates CRUD
        Route::apiResource('workout-templates', WorkoutTemplateController::class);

        // Workout Template Exercise Management
        Route::post('/workout-templates/{workoutTemplate}/exercises', [WorkoutTemplateController::class, 'addExercise']);
        Route::delete('/workout-templates/{workoutTemplate}/exercises/{exercise}', [WorkoutTemplateController::class, 'removeExercise']);
        Route::put('/workout-templates/{workoutTemplate}/exercises/{exercise}', [WorkoutTemplateController::class, 'updateExercise']);
        Route::patch('/workout-templates/{workoutTemplate}/exercises/{pivot}/swap', [WorkoutTemplateController::class, 'swapExercise']);
        Route::post('/workout-templates/{workoutTemplate}/order', [WorkoutTemplateController::class, 'updateOrder']);

        // Weekly Workout Planner
        Route::get('/planner/weekly', [WorkoutPlannerController::class, 'index']);
        Route::post('/planner/assign', [WorkoutPlannerController::class, 'assign']);
        Route::post('/planner/unassign', [WorkoutPlannerController::class, 'unassign']);

        // Workout Sessions
        Route::get('/workout-sessions/calendar', [WorkoutSessionController::class, 'calendar']);
        Route::get('/workout-sessions/today', [WorkoutSessionController::class, 'today']);
        Route::post('/workout-sessions/start', [WorkoutSessionController::class, 'start']);
        Route::post('/workout-sessions/generate', [WorkoutGeneratorController::class, 'generate']);
        Route::post('/workout-sessions/{session}/confirm', [WorkoutGeneratorController::class, 'confirm']);
        Route::post('/workout-sessions/{session}/regenerate', [WorkoutGeneratorController::class, 'regenerate']);
        Route::get('/workout-sessions/{session}', [WorkoutSessionController::class, 'show']);
        Route::post('/workout-sessions/{session}/complete', [WorkoutSessionController::class, 'complete']);
        Route::delete('/workout-sessions/{session}/cancel', [WorkoutSessionController::class, 'cancel']);

        // Workout Session Set Logs
        Route::post('/workout-sessions/{session}/sets', [WorkoutSessionController::class, 'logSet']);
        Route::put('/workout-sessions/{session}/sets/{setLog}', [WorkoutSessionController::class, 'updateSet']);
        Route::delete('/workout-sessions/{session}/sets/{setLog}', [WorkoutSessionController::class, 'deleteSet']);

        // Workout Session Exercise Management
        Route::post('/workout-sessions/{session}/exercises', [WorkoutSessionController::class, 'addExercise']);
        Route::delete('/workout-sessions/{session}/exercises/{exercise}', [WorkoutSessionController::class, 'removeExercise']);
        Route::put('/workout-sessions/{session}/exercises/{exercise}', [WorkoutSessionController::class, 'updateExercise']);
        Route::patch('/workout-sessions/{session}/exercises/{sessionExercise}/swap', [WorkoutSessionController::class, 'swapExercise']);
        Route::post('/workout-sessions/{session}/exercises/reorder', [WorkoutSessionController::class, 'reorderExercises']);

    }); // end RequiresSubscription
});

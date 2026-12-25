# Fit Nation API Documentation

This documentation provides complete information about all API resources and endpoints for React TypeScript frontend integration.

## Table of Contents

1. [Base Configuration](#base-configuration)
2. [Authentication & Partners](#authentication--partners)
3. [User Management](#user-management)
4. [Notifications](#notifications)
5. [Subscriptions & Entitlements](#subscriptions--entitlements)
6. [User Profile](#user-profile)
   - [Unit System](#unit-system)
7. [Onboarding](#onboarding)
8. [Exercises](#exercises)
9. [Muscle Groups](#muscle-groups)
10. [Categories](#categories)
11. [Exercise Classifications](#exercise-classifications)
12. [Fitness Metrics](#fitness-metrics)
13. [Plans](#plans)
14. [Routines](#routines)
15. [Programs](#programs)
16. [Browsable Routines](#browsable-routines)
17. [Workout Templates](#workout-templates)
18. [Workout Planner](#workout-planner)
19. [Workout Sessions](#workout-sessions)
20. [Nutrition](#nutrition)
21. [Complete TypeScript Definitions](#complete-typescript-definitions)
22. [Error Responses](#error-responses)

---

## Base Configuration

### Base URL
```
/api
```

### Required Headers
```typescript
const headers = {
  'Authorization': `Bearer ${token}`,
  'Content-Type': 'application/json',
  'Accept': 'application/json'
};
```

### Authentication Method
All protected endpoints require Laravel Sanctum Bearer token authentication.

### Subscription Gate
Beyond authentication, **most feature endpoints also require an active entitlement** (a paid subscription, a sponsoring gym, or an active grace period). Requests from a user without app access receive **`403 Forbidden`** with `code: "subscription_required"`. See [Subscriptions & Entitlements](#subscriptions--entitlements) for the full access model and the list of endpoints that remain accessible without a subscription.

---

## Authentication & Partners

### List Active Partners
```
GET /api/partners
```
*Public endpoint - No authentication required*

Returns all active partners for use in the mobile registration dropdown. Throttled to 30 requests/minute.

**Response (200 OK):**
```typescript
interface ActivePartnersResponse {
  data: PartnerListResource[];
}

interface PartnerListResource {
  id: number;
  name: string;
  slug: string;
  visual_identity: PartnerVisualIdentityResource | null;
}
```

**Example Response:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Fit Nation Central",
      "slug": "fit-nation-central",
      "visual_identity": {
        "logo": "https://example.com/storage/partners/logo.png",
        "primary_color": "#1a1a2e"
      }
    }
  ]
}
```

---

### Register User
```
POST /api/register
```
*Public endpoint - No authentication required*

Registers a new user under the specified partner. A verification email is sent immediately after registration. The `email_verified_at` field on `UserResource` will be `null` until the user clicks the verification link. The token is issued immediately so the app can display a "check your email" screen while optionally blocking access to protected features until verified.

**Request Body:**
```typescript
interface RegisterRequest {
  email: string;      // required, unique, lowercase email
  password: string;   // required, min 8 chars
  partner_id: number; // required, ID from GET /api/partners
}
```

**Response (201 Created):**
```typescript
interface RegisterResponse {
  message: "User registered successfully. Please check your email to verify your account.";
  user: UserResource;
  token: string;
}
```

**Error Responses:**

**422 Unprocessable Entity:**
```typescript
{
  message: "The selected partner is not currently active."
}
// OR standard Laravel validation errors, e.g.:
{
  message: "The given data was invalid.",
  errors: {
    email: ["The email has already been taken."],
    partner_id: ["The selected partner id is invalid."]
  }
}
```

---

### Resend Verification Email
```
POST /api/email/verification-notification
```
*Requires authentication (Sanctum token)*

Resends the email verification link to the authenticated user. Useful when the user did not receive the original email sent at registration. Throttled to 6 requests/minute.

**Request Body:** None

**Response (200 OK):**
```typescript
interface ResendVerificationResponse {
  message: "Verification link sent.";
}
```

**Error Response (422 Unprocessable Entity):**
```typescript
{
  message: "Email is already verified."
}
```

**Notes:**
- Call `GET /api/user` after the user returns to the app from the verification link to check whether `email_verified_at` is now set.
- The token issued at registration remains valid regardless of verification status.

---

### Login
```
POST /api/login
```

**Request Body:**
```typescript
interface LoginRequest {
  email: string;    // required
  password: string; // required
}
```

**Response (200 OK):**
```typescript
interface LoginResponse {
  message: "Login successful";
  user: UserResource;
  token: string;
}
```

**Error Response (422):**
```typescript
interface LoginError {
  message: "The given data was invalid.";
  errors: {
    email: ["The provided credentials are incorrect."];
  };
}
```

---

### Logout
```
POST /api/logout
```
*Requires authentication*

**Response (200 OK):**
```typescript
interface LogoutResponse {
  message: "Logged out successfully";
}
```

---

## User Management

### Get Current User
```
GET /api/user
```
*Requires authentication — does NOT require a subscription*

This endpoint is intentionally **not** behind the subscription gate so the app can always read the user's access state (and render the paywall accordingly). The response includes `entitlements` and a `subscription` summary — use these to decide whether to show the app or the paywall.

**Response:**
```typescript
interface GetUserResponse {
  user: UserResource;  // includes `entitlements` and `subscription` — see UserResource
}
```

**Example Response:**
```json
{
  "user": {
    "id": 42,
    "name": "John Doe",
    "email": "john@example.com",
    "entitlements": ["app_access"],
    "subscription": {
      "status": "active",
      "expires_at": "2026-07-20T12:00:00.000000Z",
      "is_trial": false,
      "is_sponsored_by_gym": false,
      "grace_period_ends_at": null,
      "free_access_kind": null,
      "access_source": "subscribed",
      "enforced": true,
      "signup_trial_days": 7
    },
    "nutrition": false,
    "email_verified_at": "2026-06-20T10:00:00.000000Z",
    "onboarding_completed_at": "2026-06-20T10:05:00.000000Z",
    "created_at": "2026-06-20T09:00:00.000000Z",
    "updated_at": "2026-06-20T10:05:00.000000Z"
  }
}
```

`nutrition` is true when the user can open Nutrition, which shows its row (see [Nutrition](#nutrition)).

---

### Delete Account
```
DELETE /api/user
```
*Requires authentication*

Permanently removes the authenticated user's account. The user's name and email are anonymized, all active tokens are revoked, and the record is soft-deleted. This action is irreversible. Deficit is then told from a queued job, so the account [Nutrition](#nutrition) made for the user is deleted too.

**Request Body:**
```typescript
interface DeleteUserRequest {
  password?: string; // Optional. When sent it must be the current password; the mobile app confirms by typing DELETE instead and sends none.
}
```

**Response:**
- `204 No Content` on success

**Error Responses:**
- `401 Unauthenticated` — no valid token provided
- `422 Unprocessable Entity` — password is missing or incorrect
  ```json
  {
    "message": "The password field is incorrect.",
    "errors": {
      "password": ["The password field is incorrect."]
    }
  }
  ```

---

## Notifications

Push notifications are delivered through the Expo Push Service. A **Device** is
the calling session: it is bound to the bearer token that registered it and is
gone when that token is revoked (logout, account deletion), so there is no
unregister endpoint. See `docs/adr/0003-a-device-is-an-authenticated-session.md`.

### Register Device
```
PUT /api/devices
```
*Requires authentication (bearer token — a cookie session cannot be a Device and gets 400)*

Idempotent for one session. Call it after sign-in and whenever the push token
or timezone changes; the same session always updates its one Device. A push
token that is already held by a different session moves to the caller.

**Request Body:**
```typescript
interface RegisterDeviceRequest {
  push_token: string;            // ExponentPushToken[...] — required
  platform: 'ios' | 'android';   // required
  timezone?: string | null;      // IANA name, e.g. 'Europe/Skopje'. Drives "18:00 local" scheduling.
  app_version?: string | null;   // e.g. '1.0.5'
  build_profile?: string | null; // 'development' | 'preview' | 'production'
  device_name?: string | null;   // e.g. 'iPhone 15'
}
```

**Response:**
```typescript
interface RegisterDeviceResponse {
  data: DeviceResource;
}

interface DeviceResource {
  id: number;
  platform: 'ios' | 'android';
  timezone: string | null;
  app_version: string | null;
  last_seen_at: string;          // ISO 8601
}
```

---

### Update Notification Settings
```
PATCH /api/notification-settings
```
*Requires authentication*

The one global push switch. Off stops every push to the user; their Devices are
kept, so turning it back on is immediate.

**Request Body:**
```typescript
interface UpdateNotificationSettingsRequest {
  push_enabled: boolean;         // required
}
```

**Response:**
```typescript
interface UpdateNotificationSettingsResponse {
  user: UserResource;            // push_enabled reflects the new value
}
```

`UserResource` carries `push_enabled: boolean` (default `true`).

---

## Subscriptions & Entitlements

App access is controlled by **entitlements**. A user has access when **any** of the following is true:

1. **Active paid subscription** — purchased through the App Store / Play Store and synced via RevenueCat.
2. **Sponsoring gym (partner)** — the user's partner is on a `sponsor` plan, so the gym pays on the member's behalf (multi-tenant: some gyms cover their members, others don't).
3. **Free access until a date** (`subscription.grace_period_ends_at` in the future) — either the **Signup Trial** (`free_access_kind: "signup_trial"`: `signup_trial_days` free days every new user gets once, when onboarding completes) or **Complimentary Access** (`free_access_kind: "complimentary"`: granted by an admin, including the launch grace). An admin grant over a running Signup Trial turns it into Complimentary Access.

There is no client-facing subscription purchase API — purchases happen in-app through RevenueCat's SDK, and the backend is updated asynchronously via webhook. **The frontend never writes subscription state; it only reads it** from `GET /api/user`, or asks the backend to re-read it from RevenueCat with [`POST /api/subscription/sync`](#sync-subscription-from-revenuecat).

### How to gate the UI

Read `GET /api/user` on launch (and after returning from a purchase) and branch on `entitlements`:

```typescript
const { user } = await (await fetch('/api/user', { headers })).json();

if (user.entitlements.includes('app_access')) {
  // Grant access to the app
} else {
  // Show the paywall
}
```

`entitlements` is the **source of truth**. The `subscription` object is supplementary detail for rendering (e.g. "Trial ends in 3 days", "Sponsored by your gym", "Renews on …").

### Endpoints that do NOT require a subscription

These remain accessible to authenticated users without app access, so the app can function up to the paywall:

| Method | Endpoint | Why |
|--------|----------|-----|
| GET | `/api/user` | Read access/entitlement state |
| POST | `/api/subscription/sync` | Repairs access for a user blocked by a late webhook |
| DELETE | `/api/user` | Account deletion must always be possible |
| POST | `/api/logout` | — |
| POST | `/api/email/verification-notification` | Email verification happens before paywall |
| POST | `/api/onboarding/complete` | Onboarding happens before the paywall |
| GET | `/api/profile` | The user's own account data |
| PUT / PATCH | `/api/profile` | Onboarding saves the profile before the paywall |
| DELETE | `/api/profile/photo` | The user's own account data |
| PUT | `/api/devices` | The session registers for push before the paywall |
| PATCH | `/api/notification-settings` | The push switch is reachable from the paywall |

Every other authenticated endpoint requires app access and returns `403` with `code: "subscription_required"` otherwise (see [Error Responses](#error-responses)).

**Enforcement flag.** The gate is switched on per environment with `SUBSCRIPTIONS_ENFORCED`. While it is off, no endpoint returns `subscription_required` and every user's `entitlements` contains `app_access`, so the app sees everyone as entitled. The `subscription` object is still reported as-is.

### The `subscription` object

```typescript
interface SubscriptionSummary {
  status: SubscriptionStatus | null;   // null if the user has never had a subscription
  expires_at: string | null;           // ISO 8601 — when the current period ends
  is_trial: boolean;                    // true while in an active trial period
  is_sponsored_by_gym: boolean;         // true when the user's gym covers access
  grace_period_ends_at: string | null;  // ISO 8601 — until-date of free access (either kind); may be in the past
  free_access_kind: FreeAccessKind | null; // why the user has (or had) free access; null when grace_period_ends_at is null
  access_source: AccessSource;          // why the user may use the app, read ignoring enforcement
  enforced: boolean;                    // whether subscriptions are enforced (SUBSCRIPTIONS_ENFORCED)
  signup_trial_days: number;            // configured Signup Trial length in days; 0 = no Signup Trial
}

type FreeAccessKind =
  | 'signup_trial'   // the free days every new user gets once, when onboarding completes
  | 'complimentary'; // access an admin granted by hand (also the launch grace)

type AccessSource =
  | 'subscribed' | 'trial' | 'cancelled' | 'billing_issue' | 'paused'  // a subscription that grants access ('trial' = store trial)
  | 'sponsored'      // the user's gym pays
  | 'signup_trial'   // free_access_kind 'signup_trial', grace_period_ends_at still ahead
  | 'complimentary'  // free_access_kind 'complimentary', grace_period_ends_at still ahead
  | 'none';          // nothing grants access — who the paywall stops once enforced

type SubscriptionStatus =
  | 'active'         // paid and current
  | 'cancelled'      // auto-renew off; access continues until expires_at
  | 'expired'        // lapsed or refunded — no access
  | 'billing_issue'  // payment failed; store is retrying
  | 'paused';        // Android-only pause; resumes automatically
```

**Notes for the frontend:**
- A `status` of `cancelled` still means the user **has access** until `expires_at` — do not gate on `status` directly; gate on `entitlements`.
- `is_sponsored_by_gym: true` means there may be **no personal subscription** — `status` can be `null` while the user still has full access. This is expected for sponsored-gym members.
- A refund sets `status` to `expired` and revokes access immediately.
- Use `access_source` to say *why* the user has access (e.g. `signup_trial` → "Free trial · N days left" from `grace_period_ends_at`; `complimentary` → "Free access until {date}"). It is the same whether or not subscriptions are enforced; while `enforced` is `false` everyone is entitled anyway, so don't show a countdown.
- `free_access_kind` and `grace_period_ends_at` are reported as stored: after the date passes they still say what the user had (e.g. a Signup Trial that ended), while `access_source` moves on.
- `signup_trial_days` is the configured length (`SUBSCRIPTIONS_SIGNUP_TRIAL_DAYS`), reported to every user so onboarding can say "N days free"; `0` means new users get no Signup Trial.

### Sync subscription from RevenueCat
```
POST /api/subscription/sync
```
*Requires authentication. Does **not** require a subscription. Throttled to 10 requests per minute per user (`429` beyond).*

Re-reads the user's subscriber from the RevenueCat REST API (app user id = `users.id`), takes the subscription behind the `app_access` entitlement and records it on the backend — the same way the webhook would. Call it after a purchase or restore, and when a request answers `403 subscription_required` while RevenueCat says the user has `app_access`. No request body.

The result is treated as current: a webhook for an older event that arrives afterwards does not undo it. Sandbox purchases are ignored in production. When RevenueCat reports no `app_access` entitlement (or a store we do not sell through) nothing is changed.

**Response `200`:** the same payload as `GET /api/user`.
```typescript
interface SyncSubscriptionResponse {
  user: UserResource;   // read entitlements / subscription as usual
}
```

**Errors** (nothing is changed on the backend in either case):

| Status | `code` | Meaning |
|--------|--------|---------|
| `500` | `subscription_sync_not_configured` | The server has no RevenueCat secret API key (`REVENUECAT_SECRET_API_KEY`). Operator error. |
| `502` | `subscription_sync_failed` | RevenueCat could not be reached or answered an error. Safe to retry later. |
| `429` | — | Throttled. |

---

## User Profile

### Get Profile
```
GET /api/profile
```
*Requires authentication*

**Response:**
```typescript
interface GetProfileResponse {
  user: UserResource;
}
```

`user.profile.height`/`user.profile.weight` are already formatted for display in the user's `unit_system` (see [Unit System](#unit-system) below) — no client-side conversion needed.

---

### Update Profile
```
PUT /api/profile
PATCH /api/profile
```
*Requires authentication*

**Request Body (all fields optional):**
```typescript
interface ProfileUpdateRequest {
  // User fields
  name?: string;                    // max 255 chars
  email?: string;                   // unique, lowercase email
  profile_photo?: File;             // image: jpeg, png, jpg, gif, max 2MB

  // Profile fields
  fitness_goal?: FitnessGoal;       // enum value
  age?: number;                     // 1-150
  gender?: Gender;                  // enum value
  unit_system?: UnitSystem;         // 'metric' or 'imperial' - see Unit System below. Omit to keep the stored preference.
  height?: number;                  // in the unit_system being submitted (cm if metric/omitted, inches if imperial) - converted and stored as cm
  weight?: number;                  // in the unit_system being submitted (kg if metric/omitted, lbs if imperial) - converted and stored as kg
  training_experience?: TrainingExperience; // enum value
  training_days_per_week?: number;  // 1-7
  split_focus?: SplitFocus | null;  // which emphasis the generated program is built from - see below
  workout_duration_minutes?: WorkoutDuration; // session length in minutes - menu values only, see below
}

type FitnessGoal = 'fat_loss' | 'muscle_gain' | 'strength' | 'general_fitness';
type Gender = 'male' | 'female' | 'other';
type TrainingExperience = 'beginner' | 'intermediate' | 'advanced';
type UnitSystem = 'metric' | 'imperial';
type SplitFocus = 'balanced' | 'upper_focus' | 'lower_focus';
type WorkoutDuration = 30 | 45 | 60 | 90 | 120;
```

**Split focus:** `split_focus` is the emphasis the member's program is built from — `balanced`, `upper_focus` or `lower_focus`. It selects which of the curated weekly splits their training frequency resolves to, so it changes which day types the week contains, not the length or difficulty of a session. Anything outside the three values is a 422. `null` is accepted and means the member has never chosen: their programs are built `balanced`. The emphasis takes effect the next time a program is generated — storing it does not touch the member's active program. It replaces an earlier rule that derived the emphasis from `gender`; gender no longer affects program generation at all.

**Session length:** `workout_duration_minutes` accepts only the menu values 30, 45, 60, 90 and 120. Any other value is a 422 with `errors.workout_duration_minutes: ["Workout duration must be one of: 30, 45, 60, 90, 120 minutes."]`. Every stored profile value is on the menu, so a client can send `user.profile.workout_duration_minutes` back unchanged. The same menu applies to `duration_minutes` on [Generate](#generate-draft-workout-session) and [Regenerate](#regenerate-draft-workout-session).

**Note:** `height`/`weight` validation bounds (50-300cm / 1-500kg) are checked *after* conversion, so they're always enforced in metric regardless of what unit the client submitted. A very large imperial value can still fail validation once converted (e.g. 1200 lbs → ~544kg, which exceeds the 500kg max) — the returned error message will reference kg, not lbs.

**Response:**
```typescript
interface ProfileUpdateResponse {
  message: "Profile updated successfully";
  user: UserResource;
}
```

---

### Unit System

The API supports both metric (kg/cm) and imperial (lbs/inches) units. **Storage is always metric internally** — conversion happens only at the API boundary, so this is purely a display/input concern for the frontend.

**What's unit-aware:**
- `user.profile.height` / `user.profile.weight` (`GET /api/profile`, and nested in `UserResource` anywhere it appears)
- `SetLogResource.weight` (logged set weights)
- `WorkoutSessionExerciseResource.target_weight` (live progression targets)
- `WorkoutTemplateResource` exercise pivot `target_weight` (template targets) — converted both for display (`GET`) and on write via `PUT /api/workout-templates/{id}/exercises/{exercise}` (log a set uses the mobile API, owner-only, same as everything else in this list)
- Request bodies that accept weight/height: `PATCH /api/profile`, `POST /api/workout-sessions/{session}/sets` (log set), `PUT /api/workout-sessions/{session}/sets/{setLog}` (update set), `PUT /api/workout-templates/{id}/exercises/{exercise}` (update template exercise)

**Not unit-aware, by design:** the internal staff/coach dashboard (session-authenticated Blade admin tooling, separate from the mobile API's `Api\WorkoutTemplateController`) always works in kg/cm regardless of any preference — that surface is staff-only and intentionally excluded from this feature.

**How the unit is resolved on write:**
1. `PATCH /api/profile` — uses `unit_system` from that request's own body if present, otherwise falls back to the user's stored preference, otherwise defaults to metric.
2. All other write endpoints (log/update set, add/update session exercise, update template exercise) — always use the user's stored `profile.unit_system` (there's no per-request override here).

**Rounding conventions (imperial display only, metric is always exact passthrough):**
- Body weight (profile): rounds to the nearest **0.5 lb**.
- Training/session weight (set logs, session/template target weights): rounds to the nearest **5 lb** (gym plate-increment convention).
- Height: rounds to the nearest whole **inch**.

**Frontend integration tip:** read `unit_system` off `user.profile.unit_system` and use it purely as a label (`"kg"` vs `"lbs"`, `"cm"` vs `"in"`) — every number the API returns is already in the right unit, so no conversion math is needed client-side except when you want to submit a new value (send it in whichever unit `unit_system` is currently set to).

---

### Delete Profile Photo
```
DELETE /api/profile/photo
```
*Requires authentication*

**Response:**
```typescript
interface DeletePhotoResponse {
  message: "Profile photo deleted successfully";
  user: UserResource;
}
```

---

## Onboarding

### Complete Onboarding
```
POST /api/onboarding/complete
```
*Requires authentication*

Generates a personalized welcome workout plan based on the user's profile. This endpoint should be called when a user completes their onboarding process. The plan is created as a custom plan that the user can fully edit.

**Request Body (optional):**
```typescript
interface CompleteOnboardingRequest {
  plan_name?: string;        // Optional: Custom name for the plan (defaults to "Your Personalized Plan")
  equipment_types?: string[]; // Optional: array of equipment codes, e.g. ["DUMBBELL", "TRX"]. Multiple values use OR logic.
  movement_patterns?: string[]; // Optional: e.g. ["PRESS", "ROW"]
  angles?: string[];           // Optional: e.g. ["FLAT", "INCLINE"]
  training_styles?: string[];  // Optional: array of training style codes, e.g. ["FUNCTIONAL"] or ["BODYBUILDING", "FUNCTIONAL"]. Multiple values use OR logic. Defaults to ["BODYBUILDING"] only when neither equipment_types nor training_styles is provided.
}
```

**Exercise filter semantics:** Within each array field, multiple values are combined with **OR** (e.g. `["FUNCTIONAL", "OLYMPIC"]` matches exercises tagged with either style). Across fields, filters are combined with **AND** (e.g. `equipment_types: ["LANDMINE"]` + `training_styles: ["FUNCTIONAL"]` requires both).

**Response (201 Created):**
```typescript
interface CompleteOnboardingResponse {
  message: "Welcome plan created successfully";
  data: CustomPlanResource;  // Full plan with workout_templates loaded (type: 'routine')
}
```

**Error Responses:**

**409 Conflict:**
```typescript
{
  message: "Onboarding has already been completed"
}
```

**422 Unprocessable Entity:**
```typescript
{
  message: "User profile is required for personalized plan generation"
}
// OR
{
  message: "Fitness goal is required for personalized plan generation"
}
// OR
{
  message: "Training experience is required for personalized plan generation"
}
// OR
{
  message: "Training days per week is required for personalized plan generation"
}
// OR
{
  message: "Workout duration is required for personalized plan generation"
}
```

**500 Internal Server Error:**
```typescript
{
  message: "Failed to complete onboarding. Please try again later."
}
```

**Notes:**
- This endpoint can only be called once per user. If `onboarding_completed_at` is already set, it will return a 409 Conflict error.
- The generated plan is automatically set as active (`is_active: true`) and marked as auto-generated (`is_auto_generated: true`).
- The workout split is determined by the pair (`training_days_per_week`, `split_focus`), looked up in a curated catalog covering every focus at 1-7 days. A member with no `split_focus` is built `balanced`. The generated plan's `description` names the focus it was built from.
- **The catalog is staff-maintained and editable in the admin panel, so clients must not hard-code which day types a given pair produces.** This document previously listed the day types per frequency; that table had drifted from the live catalog and has been removed rather than re-synced. The authoritative list is the admin panel's Workout Splits page; the day types a member actually received are in their plan's workout names.
- Each workout template is generated from the user's fitness goal, training experience and `workout_duration_minutes`. The duration picks each day's Tier, which decides how many exercises it gets: 30 → Express, 45 or 60 → Standard, 90 or 120 → Extended (see the session length notes under [Generate Draft Workout Session](#generate-draft-workout-session)).

---

## Exercises

### List All Exercises
```
GET /api/exercises
```
*Requires authentication*

Archived exercises are left out of the list and of search results. They are
still returned by `GET /api/exercises/{id}` and wherever they are already used
(plan workouts, sessions, history).

**Response:**
```typescript
interface ExerciseListResponse {
  data: ExerciseResource[];
}
```

---

### Get Single Exercise
```
GET /api/exercises/{id}
```
*Requires authentication*

**Response:**
```typescript
interface ExerciseShowResponse {
  data: ExerciseResource;
}
```

---

### Create Exercise
```
POST /api/exercises
```
*Requires authentication + admin role*

**Request Body:**
```typescript
interface CreateExerciseRequest {
  name: string;              // required, max 255 chars
  description?: string;      // optional, max 5000 chars
  category_id: number;       // required, must be workout category
  image?: string;            // optional, storage path, max 255 chars
  default_rest_sec?: number; // optional, min 0, defaults to 90
}
```

**Response (201 Created):**
```typescript
interface CreateExerciseResponse {
  message: "Exercise created successfully";
  data: ExerciseResource;
}
```

---

### Update Exercise
```
PUT /api/exercises/{id}
PATCH /api/exercises/{id}
```
*Requires authentication + admin role*

**Request Body:**
```typescript
interface UpdateExerciseRequest {
  name: string;              // required, max 255 chars
  description?: string;      // optional, max 5000 chars
  category_id: number;       // required, must be workout category
  default_rest_sec?: number; // optional, min 0
  image?: File;              // optional, image file max 5MB
  video?: File;              // optional, video file max 50MB
}
```

**Response:**
```typescript
interface UpdateExerciseResponse {
  message: "Exercise updated successfully";
  data: ExerciseResource;
}
```

---

### Delete Exercise
```
DELETE /api/exercises/{id}
```
*Requires authentication + admin role*

An exercise used in any plan, session or logged set is **archived**, not
deleted: it leaves the catalogue, search and pickers, and every plan and history
row that uses it is kept. Only an exercise nobody used is deleted.

**Response:**
```typescript
interface DeleteExerciseResponse {
  message: "Exercise deleted successfully" | "Exercise archived successfully";
}
```

---

### Get Exercise Performance History
```
GET /api/exercises/{id}/history
```
*Requires authentication (owner only - user's own data)*

**Query Parameters (optional):**
```typescript
interface ExerciseHistoryQueryParams {
  limit?: number;        // Optional: Limit number of data points (default: all)
  start_date?: string;   // Optional: Filter from date (YYYY-MM-DD)
  end_date?: string;     // Optional: Filter to date (YYYY-MM-DD)
}
```

**Response:**
```typescript
interface ExerciseHistoryResponse {
  data: ExerciseHistoryResource;
}

interface ExerciseHistoryResource {
  exercise_id: number;
  exercise_name: string;
  stats: ExerciseHistoryStats;
  performance_data: PerformanceDataPoint[];
}

interface ExerciseHistoryStats {
  current_weight: number;      // Most recent weight used (kg)
  best_weight: number;         // Highest weight ever used (kg)
  current_best_set_reps: number; // Best single-set reps from most recent session (useful for bodyweight exercises)
  best_set_reps: number;       // All-time best single-set reps (useful for bodyweight exercises)
  total_sessions: number;       // Total number of completed sessions with this exercise
  first_session_date: string | null; // ISO date string of first session (YYYY-MM-DD)
  last_session_date: string | null; // ISO date string of most recent session (YYYY-MM-DD)
}

interface PerformanceDataPoint {
  date: string;                // ISO date string (YYYY-MM-DD)
  session_id: number;          // Workout session ID (for reference)
  weight: number;              // Best/max weight used in that session (kg)
  best_set_reps: number;       // Highest reps in a single set for that session (useful for bodyweight exercises)
  reps: number;                // Total reps across all sets in that session
  volume: number;              // Total volume = sum of (weight × reps) for all sets
  sets: number;                // Number of sets performed
}
```

**Example Response:**
```json
{
  "data": {
    "exercise_id": 42,
    "exercise_name": "Leg Press",
    "stats": {
      "current_weight": 32,
      "best_weight": 32,
      "current_best_set_reps": 12,
      "best_set_reps": 12,
      "total_sessions": 5,
      "first_session_date": "2024-01-01",
      "last_session_date": "2024-01-15"
    },
    "performance_data": [
      {
        "date": "2024-01-01",
        "session_id": 101,
        "weight": 25,
        "best_set_reps": 10,
        "reps": 30,
        "volume": 750,
        "sets": 3
      },
      {
        "date": "2024-01-15",
        "session_id": 120,
        "weight": 32,
        "best_set_reps": 12,
        "reps": 30,
        "volume": 960,
        "sets": 3
      }
    ]
  }
}
```

**Notes:**
- Only returns data from completed workout sessions (`completed_at IS NOT NULL`)
- Performance data is ordered chronologically (oldest first)
- Weight represents the maximum weight used in that session
- Volume is calculated as the sum of (weight × reps) for each set
- If no history exists, returns empty `performance_data` array with stats set to 0/null

---

## Muscle Groups

### List All Muscle Groups
```
GET /api/muscle-groups
```
*Requires authentication*

**Query Parameters:**
```typescript
interface MuscleGroupQueryParams {
  body_region?: 'upper' | 'lower' | 'core'; // optional filter
}
```

**Response:**
```typescript
interface MuscleGroupListResponse {
  data: MuscleGroupResource[];
}
```

---

### Get Single Muscle Group
```
GET /api/muscle-groups/{id}
```
*Requires authentication*

**Response:**
Returns muscle group with associated exercises loaded.
```typescript
// MuscleGroupResource with exercises relationship
```

---

## Categories

Categories represent exercise equipment types used to classify exercises.

### List All Categories
```
GET /api/categories
```
*Requires authentication*

**Query Parameters:**
```typescript
interface CategoryQueryParams {
  type?: 'workout'; // optional filter by category type
}
```

**Response:**
```typescript
interface CategoryListResponse {
  data: CategoryResource[];
}
```

**Example Response:**
```json
{
  "data": [
    {
      "id": 1,
      "type": "workout",
      "name": "Bodyweight",
      "slug": "bodyweight",
      "display_order": 1,
      "icon": "🤸",
      "color": "#ef4444",
      "created_at": "2024-01-01T00:00:00.000000Z",
      "updated_at": "2024-01-01T00:00:00.000000Z"
    },
    {
      "id": 2,
      "type": "workout",
      "name": "Dumbbell",
      "slug": "dumbbell",
      "display_order": 2,
      "icon": "🏋️",
      "color": "#3b82f6",
      "created_at": "2024-01-01T00:00:00.000000Z",
      "updated_at": "2024-01-01T00:00:00.000000Z"
    }
  ]
}
```

---

### Get Single Category
```
GET /api/categories/{id}
```
*Requires authentication*

**Response:**
Returns category with associated exercises loaded.
```typescript
interface CategoryShowResponse {
  data: CategoryResource;
}

// CategoryResource includes exercises relationship when loaded
```

**Available Category Types:**
- `bodyweight` - Bodyweight exercises (e.g., Push-ups, Pull-ups, Dips)
- `dumbbell` - Dumbbell exercises (e.g., Dumbbell Bench Press, Dumbbell Curl)
- `barbell` - Barbell exercises (e.g., Barbell Bench Press, Deadlift, Squat)
- `machine-plate-loaded` - Plate-loaded machine exercises (e.g., Plate-Loaded Chest Press, Leg Press)
- `machine-cable` - Cable-based machine exercises (e.g., Lat Pulldown, Machine Row, Leg Extensions)
- `cable` - Free cable exercises (e.g., Cable Fly, Cable Curl, Cable Row)
- `bands` - Resistance band exercises
- `trx` - TRX suspension training exercises

---

## Exercise Classifications

Exercise classification lookup tables used by the workout generator (Fit Nation Engine) to categorize exercises by movement pattern, target region, equipment type, and angle.

### List Movement Patterns
```
GET /api/movement-patterns
```
*Requires authentication*

**Response:**
```typescript
interface MovementPatternListResponse {
  data: MovementPatternResource[];
}
```

**Example Response:**
```json
{
  "data": [
    { "id": 1, "code": "PRESS", "name": "Press", "display_order": 1 },
    { "id": 2, "code": "FLY", "name": "Fly", "display_order": 2 },
    { "id": 3, "code": "DIP", "name": "Dip", "display_order": 3 },
    { "id": 4, "code": "ROW", "name": "Row", "display_order": 4 },
    { "id": 5, "code": "PULL_VERTICAL", "name": "Vertical Pull", "display_order": 5 }
  ]
}
```

---

### List Target Regions
```
GET /api/target-regions
```
*Requires authentication*

**Response:**
```typescript
interface TargetRegionListResponse {
  data: TargetRegionResource[];
}
```

**Example Response:**
```json
{
  "data": [
    { "id": 1, "code": "UPPER_PUSH", "name": "Upper Push", "display_order": 1 },
    { "id": 2, "code": "UPPER_PULL", "name": "Upper Pull", "display_order": 2 },
    { "id": 3, "code": "LOWER", "name": "Lower Body", "display_order": 3 },
    { "id": 4, "code": "ARMS", "name": "Arms", "display_order": 4 },
    { "id": 5, "code": "CORE", "name": "Core", "display_order": 5 },
    { "id": 6, "code": "FULL_BODY", "name": "Full Body", "display_order": 6 }
  ]
}
```

`FULL_BODY` is requested on its own only (see [Generate Draft Workout Session](#generate-draft-workout-session)).

---

### List Equipment Types
```
GET /api/equipment-types
```
*Requires authentication*

**Response:**
```typescript
interface EquipmentTypeListResponse {
  data: EquipmentTypeResource[];
}
```

**Example Response:**
```json
{
  "data": [
    { "id": 1, "code": "BARBELL", "name": "Barbell", "display_order": 1 },
    { "id": 2, "code": "DUMBBELL", "name": "Dumbbell", "display_order": 2 },
    { "id": 3, "code": "CABLE", "name": "Cable", "display_order": 3 },
    { "id": 4, "code": "MACHINE", "name": "Machine", "display_order": 4 },
    { "id": 5, "code": "BODYWEIGHT", "name": "Bodyweight", "display_order": 5 }
  ]
}
```

---

### List Angles
```
GET /api/angles
```
*Requires authentication*

**Response:**
```typescript
interface AngleListResponse {
  data: AngleResource[];
}
```

**Example Response:**
```json
{
  "data": [
    { "id": 1, "code": "FLAT", "name": "Flat", "display_order": 1 },
    { "id": 2, "code": "INCLINE", "name": "Incline", "display_order": 2 },
    { "id": 3, "code": "DECLINE", "name": "Decline", "display_order": 3 },
    { "id": 4, "code": "VERTICAL", "name": "Vertical", "display_order": 4 },
    { "id": 5, "code": "HORIZONTAL", "name": "Horizontal", "display_order": 5 }
  ]
}
```

---

## Fitness Metrics

### Get Fitness Metrics
```
GET /api/user/fitness-metrics
```
*Requires authentication*

**Response:**
```typescript
interface FitnessMetricsResponse {
  success: true;
  data: {
    strength_score: StrengthScore;
    strength_balance: StrengthBalance;
    weekly_progress: WeeklyProgress;
  };
  message: "Fitness metrics retrieved successfully";
}

interface StrengthScore {
  current: number;           // Relative strength score
  level: StrengthLevel;      // Based on demographics
  recent_gain: number;       // Change in last 30 days
  gain_period: "last_30_days";
  percentile?: number;        // 0-100, percentile ranking compared to similar users in same partner
  muscle_groups?: Record<string, number>; // Strength scores by muscle group (chest, back, shoulders, arms, legs, core)
}

type StrengthLevel = 'BEGINNER' | 'INTERMEDIATE' | 'ADVANCED';

interface StrengthBalance {
  percentage: number;        // 0-100, how balanced training is
  level: BalanceLevel;
  recent_change: number;     // Change from previous period
  muscle_groups: Record<MuscleGroupName, number>; // % distribution
  percentile?: number;       // 0-100, percentile ranking compared to similar users in same partner (optional)
}

type BalanceLevel = 'EXCELLENT' | 'GOOD' | 'FAIR' | 'NEEDS_IMPROVEMENT';

type MuscleGroupName = 
  | 'chest' | 'lats' | 'upper back' | 'lower back'
  | 'front delts' | 'side delts' | 'rear delts' | 'traps'
  | 'biceps' | 'triceps' | 'forearms'
  | 'quadriceps' | 'hamstrings' | 'glutes' | 'calves'
  | 'abs' | 'obliques';

interface WeeklyProgress {
  percentage: number;        // Absolute change %
  trend: 'up' | 'down' | 'same';
  current_week_workouts: number;
  previous_week_workouts: number;
  current_week_volume?: number;          // Total volume in lbs for current week (converted from KG stored in DB) (optional)
  current_week_time_minutes?: number;   // Total time in minutes for current week (optional)
  previous_week_volume?: number;        // Total volume in lbs for previous week (converted from KG stored in DB) (optional)
  volume_difference?: number;           // Difference in volume between weeks (optional)
  volume_difference_percent?: number;   // Percentage difference in volume (optional)
  daily_breakdown?: Array<{              // Daily data for the current week (optional)
    day_of_week: number;                // 0 = Monday, 1 = Tuesday, ..., 6 = Sunday
    date: string;                       // ISO date string (e.g., "2024-01-15")
    volume: number;                     // Volume in lbs for that day (converted from KG stored in DB)
    workouts: number;                   // Number of workouts
    time_minutes: number;                // Time spent in minutes
  }>;
  historical_weeks?: Array<{ week: string, workouts: number }>; // Historical weekly workout counts for last 8 weeks (optional)
}
```

---

## Plans

Plans are managed at `/api/plans`. All responses use `PlanResource`, which includes `cover_image` (full URL or null).

### List Plans
```
GET /api/plans
```
*Requires authentication*

**Response:**
```typescript
interface PlanListResponse {
  data: PlanResource[];
}
```

### Get Single Plan
```
GET /api/plans/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface PlanShowResponse {
  data: PlanResource;
}
```

### Create Plan
```
POST /api/plans
```
*Requires authentication*

**Request Body (JSON):**
```typescript
interface StorePlanRequest {
  name: string;           // required, max 255 chars
  description?: string;   // optional
  is_active?: boolean;    // optional, defaults to false
}
```

**Request Body (multipart/form-data)** — when sending a cover image:
- `name` (required), `description` (optional), `is_active` (optional)
- `cover_image` (optional): image file (JPEG, PNG, WebP), max 5MB

**Response (201 Created):**
```typescript
interface CreatePlanResponse {
  message: "Plan created successfully";
  data: PlanResource;
}
```

### Regenerate Personalized Plan
```
POST /api/plans/regenerate
```
*Requires authentication*

Creates a new 5-week personalized program from the user's profile (same algorithm as onboarding). Any **active** plan with `is_auto_generated: true` for this user is deactivated (`is_active` set to `false`); templates and workout history on older plans remain in the database for calendars and history. The new plan is set active with `is_auto_generated: true`.

Requires onboarding to be complete and the same profile fields as plan generation (fitness goal, training experience, training days per week, workout duration).

**Request Body (optional):**
```typescript
interface RegeneratePlanRequest {
  plan_name?: string;        // Optional display name (defaults to "Your Personalized Plan")
  equipment_types?: string[]; // Optional: array of equipment codes. Multiple values use OR logic.
  movement_patterns?: string[]; // Optional
  angles?: string[];           // Optional
  training_styles?: string[];  // Optional: array of training style codes. Multiple values use OR logic. Defaults to ["BODYBUILDING"] only when neither equipment_types nor training_styles is provided.
}
```

**Exercise filter semantics:** Same as [Complete Onboarding](#complete-onboarding) — OR within each array field, AND across fields.

**Response (201 Created):**
```typescript
interface RegeneratePlanResponse {
  message: "Personalized plan created successfully";
  data: CustomPlanResource;  // Full plan with workout_templates loaded
}
```

**Error Responses:**

**422 Unprocessable Entity:** Same profile validation messages as [Complete Onboarding](#complete-onboarding) (`"… required for personalized plan generation"`).

**500 Internal Server Error:**
```typescript
{
  message: "Failed to regenerate plan. Please try again later."
}
```

**Notes:**
- Does not change `onboarding_completed_at`.
- Users may still have another plan type (e.g. cloned PT program) active depending on earlier actions; only auto-generated active plans are deactivated by this endpoint before creating the new one.

### Update Plan
```
PUT /api/plans/{id}
PATCH /api/plans/{id}
```
*Requires authentication (owner only)*

**Request Body (JSON):**
```typescript
interface UpdatePlanRequest {
  name: string;           // required, max 255 chars
  description?: string;    // optional
  is_active?: boolean;     // optional
}
```

**Request Body (multipart/form-data)** — when sending a new cover image:
- Same as JSON, plus optional `cover_image` file (JPEG, PNG, WebP, max 5MB). Replaces existing cover image.

**Response:**
```typescript
interface UpdatePlanResponse {
  message: "Plan updated successfully";
  data: PlanResource;
}
```

### Delete Plan
```
DELETE /api/plans/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface DeletePlanResponse {
  message: "Plan deleted successfully";
}
```

---

## Routines

Routines are user-created flexible workout collections. Users have full CRUD control over their routines. Routines differ from programs in that they are fully editable and don't have duration/progress tracking. Users can perform any workout from a routine as many times as they want.

### List User's Routines
```
GET /api/custom-plans
```
*Requires authentication*

**Response:**
```typescript
interface RoutineListResponse {
  data: CustomPlanResource[];
}

interface CustomPlanResource {
  id: number;
  name: string;
  description: string | null;
  is_active: boolean;
  is_auto_generated: boolean;
  type: 'routine';
  workout_templates: WorkoutTemplateResource[] | null;
  created_at: string;
  updated_at: string;
}
```

---

### Get Single Routine
```
GET /api/custom-plans/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface RoutineShowResponse {
  data: CustomPlanResource;
}
```

---

### Create Routine
```
POST /api/custom-plans
```
*Requires authentication*

**Request Body:**
```typescript
interface StoreCustomPlanRequest {
  name: string;          // required, max 255 chars
  description?: string;  // optional
  is_active?: boolean;   // optional, defaults to false
}
```

**Response (201 Created):**
```typescript
interface CreateRoutineResponse {
  message: "Routine created successfully";
  data: CustomPlanResource;
}
```

---

### Update Routine
```
PUT /api/custom-plans/{id}
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface UpdateCustomPlanRequest {
  name: string;          // required, max 255 chars
  description?: string;  // optional
  is_active?: boolean;   // optional
}
```

**Response:**
```typescript
interface UpdateRoutineResponse {
  message: "Routine updated successfully";
  data: CustomPlanResource;
}
```

---

### Delete Routine
```
DELETE /api/custom-plans/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface DeleteRoutineResponse {
  message: "Routine deleted successfully";
}
```

---

## Programs

Programs are structured workout plans with duration tracking and progress. There are two sources:

1. **Library Programs** (`type: 'program'`, `partner_id` set, `user_id` null) - Partner-designed programs available for users to clone
2. **User Programs** (`type: 'program'`, `user_id` set) - Programs that users have cloned from the library

Users can browse their partner's library and clone programs to their account. Programs track progress and provide next-workout suggestions.

### Plan Types

| Type | Description | Editable | Has Duration | Ownership |
|------|-------------|----------|--------------|-----------|
| `routine` | User-created flexible workout collection | Full CRUD | No | `user_id` set |
| `routine` | Partner-provided browsable workouts | Read-only (browse & start) | No | `partner_id` set, `user_id` null |
| `program` | Partner-designed program template | Read-only (browse & clone) | Yes | `partner_id` set, `user_id` null |
| `program` | User's cloned program from library | Toggle active only | Yes | `user_id` set |

**Note:** Ownership is determined by the `user_id` and `partner_id` fields. A plan with `partner_id` set and `user_id` null is partner-provided (library/browsable). A plan with `user_id` set is user-owned.

### List User's Programs
```
GET /api/programs
```
*Requires authentication*

Returns programs that the user has cloned from their partner's library (type: `program`).

**Response:**
```typescript
interface ProgramListResponse {
  data: ProgramResource[];
}

interface ProgramResource {
  id: number;
  name: string;
  description: string | null;
  duration_weeks: number | null;
  is_active: boolean;
  is_auto_generated: boolean;        // true for profile-generated programs (onboarding/regenerate)
  type: 'program';
  is_library_plan: boolean;          // false for user's cloned programs
  progress_percentage: number | null; // Calculated from completed workouts
  next_workout: WorkoutTemplateResource | null;
  workout_templates: WorkoutTemplateResource[] | null;
  created_at: string;
  updated_at: string;
}
```

---

### Browse Partner Library
```
GET /api/programs/library
```
*Requires authentication*

Returns partner library programs (`type: 'program'`, `partner_id` set, `user_id` null) available for cloning. Empty array if user has no partner.

**Response:**
```typescript
interface ProgramLibraryResponse {
  data: ProgramResource[];
}

// ProgramResource with is_library_plan: true indicates partner-provided library program
```

---

### Get Single Program
```
GET /api/programs/{id}
```
*Requires authentication*

Can view either own cloned programs or partner library programs.

**Response:**
```typescript
interface ProgramShowResponse {
  data: ProgramResource;
}
```

---

### Clone Library Program
```
POST /api/programs/{id}/clone
```
*Requires authentication*

Clones a partner library program (`type: 'program'`, `partner_id` set, `user_id` null) to the user's account with all workout templates and exercises. The cloned program remains `type: 'program'` but becomes owned by the user (`user_id` set, `partner_id` null).

**Response (201 Created):**
```typescript
interface CloneProgramResponse {
  message: "Program cloned successfully";
  data: ProgramResource;  // The new cloned program (type: 'program')
}
```

**Error Responses:**
- `403`: "Only library programs can be cloned"
- `403`: "Unauthorized" (program belongs to different partner)

---

### Update Program (Toggle Active Only)
```
PATCH /api/programs/{id}
```
*Requires authentication (owner only)*

Users can only toggle `is_active` status on their cloned programs. All other fields are read-only.

**Request Body:**
```typescript
interface UpdateProgramRequest {
  is_active: boolean;  // required
}
```

**Response:**
```typescript
interface UpdateProgramResponse {
  message: "Program updated successfully";
  data: ProgramResource;
}
```

---

### Delete Program
```
DELETE /api/programs/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface DeleteProgramResponse {
  message: "Program deleted successfully";
}
```

---

### Get Next Workout
```
GET /api/programs/{id}/next-workout
```
*Requires authentication (owner only)*

Returns the next uncompleted workout template in the program sequence.

**Response:**
```typescript
interface NextWorkoutResponse {
  data: WorkoutTemplateResource | null;  // null if all workouts completed
}
```

---

## Browsable Routines

Browsable routines are partner-provided repeatable workout collections. Users can browse these routines and start any workout from them as many times as they want without cloning or setting them as active. These routines are identified by `type: 'routine'` with `partner_id` set and `user_id` null.

### List Partner Routines
```
GET /api/routines
```
*Requires authentication*

Returns active partner-provided routine plans available for browsing. Empty array if user has no partner.

**Response:**
```typescript
interface RoutinePlanListResponse {
  data: RoutinePlanResource[];
}

interface RoutinePlanResource {
  id: number;
  name: string;
  description: string | null;
  cover_image: string | null;  // Full URL
  is_active: boolean;
  type: 'routine';
  workout_templates: WorkoutTemplateResource[] | null;
  created_at: string;
  updated_at: string;
}
```

---

### Get Single Browsable Routine
```
GET /api/routines/{routine}
```
*Requires authentication*

Returns a single partner-provided routine plan with all workout templates. Users can start any workout from this routine directly without cloning.

**Response:**
```typescript
interface RoutinePlanShowResponse {
  data: RoutinePlanResource;
}
```

**Error Responses:**
- `403`: "Unauthorized" (routine belongs to different partner)
- `400`: "Not a browsable routine" (not a partner-provided routine)

**Notes:**
- Users can start workouts from these routines using `POST /api/workout-sessions/start` with the `template_id` from any workout template in the routine
- No cloning or activation needed - users can start workouts directly
- Workouts can be performed multiple times without restrictions

---

## Workout Templates

Workout templates define reusable workout structures with exercises and targets.

### List All Workout Templates
```
GET /api/workout-templates
```
*Requires authentication*

**Response:**
```typescript
interface WorkoutTemplateListResponse {
  data: WorkoutTemplateResource[];
}
```

---

### Get Single Workout Template
```
GET /api/workout-templates/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface WorkoutTemplateShowResponse {
  data: WorkoutTemplateResource;
}
```

---

### Create Workout Template
```
POST /api/workout-templates
```
*Requires authentication*

**Request Body:**
```typescript
interface CreateWorkoutTemplateRequest {
  plan_id: number;       // required, must belong to user
  name: string;          // required, max 255 chars
  description?: string;  // optional
  day_of_week?: number;  // optional, 0-6 (Mon=0, Sun=6)
}
```

**Response (201 Created):**
```typescript
interface CreateWorkoutTemplateResponse {
  message: "Workout template created successfully";
  data: WorkoutTemplateResource;
}
```

---

### Update Workout Template
```
PUT /api/workout-templates/{id}
PATCH /api/workout-templates/{id}
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface UpdateWorkoutTemplateRequest {
  plan_id?: number;      // optional, must belong to user
  name: string;          // required, max 255 chars
  description?: string;  // optional
  day_of_week?: number;  // optional, 0-6
}
```

**Response:**
```typescript
interface UpdateWorkoutTemplateResponse {
  message: "Workout template updated successfully";
  data: WorkoutTemplateResource;
}
```

---

### Delete Workout Template
```
DELETE /api/workout-templates/{id}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface DeleteWorkoutTemplateResponse {
  message: "Workout template deleted successfully";
}
```

---

### Add Exercise to Template
```
POST /api/workout-templates/{workoutTemplate}/exercises
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface AddTemplateExerciseRequest {
  exercise_id: number;       // required, must exist
}
```

**Note:** Only `exercise_id` is accepted at add-time — the exercise is added with default pivot values (order is assigned automatically). To set `target_sets`/`target_weight`/etc., follow up with `PUT .../exercises/{exercise}` (below) using the pivot ID returned in the response.

**Response (201 Created):**
```typescript
interface AddTemplateExerciseResponse {
  message: "Exercise added successfully";
  data: WorkoutTemplateResource;
}
```

---

### Update Exercise in Template
```
PUT /api/workout-templates/{workoutTemplate}/exercises/{exercise}
```
*Requires authentication (owner only)*

**Note:** `{exercise}` is the `WorkoutTemplateExercise` pivot ID, not the exercise ID.

**Request Body:**
```typescript
interface UpdateTemplateExerciseRequest {
  target_sets?: number;      // optional, min 1
  min_target_reps?: number;  // optional, min 1
  max_target_reps?: number;  // optional, min 1, must be >= min_target_reps
  target_weight?: number;    // optional, min 0 - in the user's unit_system (lbs if imperial, kg if metric); converted and stored as kg
  rest_seconds?: number;     // optional, min 0
}
```

**Response:**
```typescript
interface UpdateTemplateExerciseResponse {
  message: "Exercise updated successfully";
  data: WorkoutTemplateResource;
}
```

---

### Remove Exercise from Template
```
DELETE /api/workout-templates/{workoutTemplate}/exercises/{exercise}
```
*Requires authentication (owner only)*

**Note:** `{exercise}` is the `WorkoutTemplateExercise` pivot ID.

**Response:**
```typescript
interface RemoveTemplateExerciseResponse {
  message: "Exercise removed successfully";
  data: WorkoutTemplateResource;
}
```

---

### Reorder Exercises in Template
```
POST /api/workout-templates/{workoutTemplate}/order
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface ReorderTemplateExercisesRequest {
  order: number[];  // Array of WorkoutTemplateExercise IDs in desired order
}
```

**Response:**
```typescript
interface ReorderTemplateExercisesResponse {
  message: "Order updated successfully";
  data: WorkoutTemplateResource;
}
```

---

## Workout Planner

The planner provides a weekly view of scheduled workouts.

### Get Weekly Planner
```
GET /api/planner/weekly
```
*Requires authentication*

**Response:**
```typescript
interface WeeklyPlannerResponse {
  data: {
    weekly_plan: DayPlan[];
    available_templates: WorkoutTemplateResource[];
  };
}

interface DayPlan {
  day_of_week: number;                    // 0-6 (Mon=0, Sun=6)
  day_name: string;                       // "Monday", "Tuesday", etc.
  template: WorkoutTemplateResource | null;
}
```

---

### Assign Template to Day
```
POST /api/planner/assign
```
*Requires authentication*

**Request Body:**
```typescript
interface AssignTemplateRequest {
  template_id: number;   // required, must belong to user
  day_of_week: number;   // required, 0-6
}
```

**Response:**
```typescript
interface AssignTemplateResponse {
  message: "Workout assigned successfully";
  data: WorkoutTemplateResource;
}
```

---

### Unassign Template from Day
```
POST /api/planner/unassign
```
*Requires authentication*

**Request Body:**
```typescript
interface UnassignTemplateRequest {
  template_id: number;   // required, must belong to user
}
```

**Response:**
```typescript
interface UnassignTemplateResponse {
  message: "Workout unassigned successfully";
  data: WorkoutTemplateResource;
}
```

---

## Workout Sessions

Workout sessions track actual performed workouts with logged sets.

### Get Calendar View
```
GET /api/workout-sessions/calendar
```
*Requires authentication*

**Query Parameters:**
```typescript
interface CalendarQueryParams {
  start_date: string;  // required, format: YYYY-MM-DD
  end_date: string;    // required, format: YYYY-MM-DD
}
```

**Response:**
```typescript
interface CalendarResponse {
  data: {
    sessions: WorkoutSessionCalendarResource[];
    date_range: {
      start: string;
      end: string;
    };
  };
}
```

---

### Get Today's Workout
```
GET /api/workout-sessions/today
```
*Requires authentication*

**Response:**
```typescript
interface TodayWorkoutResponse {
  data: {
    template: WorkoutTemplate | null;  // Scheduled template for today
    // Active or draft session if one exists. A full Session Detail — byte for
    // byte what GET /api/workout-sessions/{session} returns for the same
    // session, exercises and progress included.
    session: WorkoutSessionResource | null;
  };
}
```

---

### Start Workout Session
```
POST /api/workout-sessions/start
```
*Requires authentication*

**Request Body:**
```typescript
interface StartSessionRequest {
  template_id?: number;  // optional, creates blank session if not provided
}
```

**Response (201 Created):**
```typescript
interface StartSessionResponse {
  data: WorkoutSessionResource;
  message: "Workout session started successfully";
}
```

**Note:** If a session already exists for today, returns the existing session.

---

### Generate Draft Workout Session
```
POST /api/workout-sessions/generate
```
*Requires authentication*

Generates a new workout session in draft status. Creates a session with exercises that can be modified before confirming. User can then confirm to start the workout or regenerate for different exercises.

**Request Body:**
```typescript
interface GenerateWorkoutRequest {
  target_regions?: string[];           // optional, e.g., ["UPPER_PUSH", "UPPER_PULL"] - defaults to a Full Body day if not provided. FULL_BODY is valid only on its own (422 when combined with other regions)
  equipment_types?: string[];          // optional, array of equipment codes, e.g. ["DUMBBELL", "TRX"] — defaults to all if not provided. Multiple values use OR logic.
  movement_patterns?: string[];        // optional, e.g., ["PRESS", "FLY", "DIP"]
  angles?: string[];                   // optional, e.g., ["FLAT", "INCLINE", "DECLINE"]
  training_styles?: string[];          // optional, array of training style codes, e.g. ["FUNCTIONAL"] or ["BODYBUILDING", "FUNCTIONAL"]. Multiple values use OR logic. Defaults to ["BODYBUILDING"] only when neither equipment_types nor training_styles is provided.
  duration_minutes?: 30 | 45 | 60 | 90 | 120;  // optional, session length in minutes - menu values only; uses profile workout_duration_minutes if not provided
}
```

There is no difficulty parameter: the user's profile `training_experience` always applies.

**Defaults:**
- If `target_regions` not provided → system generates a Full Body day (push focus), same as `["FULL_BODY"]`
- If `equipment_types` not provided → system uses all available equipment types
- If neither `training_styles` nor `equipment_types` is provided → defaults to `["BODYBUILDING"]`
- If only `equipment_types` is provided (or `training_styles` is omitted / `[]`) → no training style filter is applied (all exercises matching that equipment)
- If the client sends `training_styles: ["BODYBUILDING"]` together with **any** functional equipment (`TRX`, `LANDMINE`, `KETTLEBELL`, `BAND`, `MEDICINE_BALL`) — including mixed selections such as `["DUMBBELL", "TRX"]` — the backend treats that as an implicit default (no style selected) and ignores the bodybuilding filter — omit `training_styles` or send `[]` instead when no style is selected
- If multiple `equipment_types` are provided → exercises matching **any** listed equipment (OR), e.g. `["DUMBBELL", "TRX"]`
- If multiple `training_styles` are provided → exercises tagged with **any** listed style (OR), e.g. `["FUNCTIONAL", "OLYMPIC"]`
- If both `equipment_types` and `training_styles` are provided → exercises must satisfy **both** filters (AND), e.g. `["LANDMINE"]` + `["FUNCTIONAL"]` or `["TRX"]` + `["BODYBUILDING", "FUNCTIONAL"]`
- If `duration_minutes` not provided → system uses user profile `workout_duration_minutes` (60 if the profile has none)

**Note:** The frontend should map user-friendly labels (e.g., "Push", "Pull", "Legs", "Full Body") to target region codes. For example:
- "Push" → `["UPPER_PUSH"]`
- "Pull" → `["UPPER_PULL"]`
- "Legs" → `["LOWER"]`
- "Upper Body" → `["UPPER_PUSH", "UPPER_PULL"]`
- "Lower Body" → `["LOWER", "CORE"]`
- "Full Body" → `["FULL_BODY"]`, `["UPPER_PUSH", "UPPER_PULL", "LOWER"]`, or omit `target_regions` entirely

**Day types:** the region set (order-insensitive, except that the first region of a Full Body request picks its focus) decides the day:
- `["UPPER_PUSH"]`, `["UPPER_PUSH", "ARMS"]` → Push day
- `["UPPER_PULL"]`, `["UPPER_PULL", "ARMS"]` → Pull day
- `["UPPER_PUSH", "UPPER_PULL"]`, `["UPPER_PUSH", "UPPER_PULL", "ARMS"]` → Upper day (its arms exercise is included at 90/120 minutes only)
- `["LOWER"]`, `["LOWER", "CORE"]` → Lower day
- `["ARMS"]` → Arms day
- `[]`, `["FULL_BODY"]`, push + pull + lower, or all five combinable regions → Full Body day
- Any other combination → a day composed from each region's exercises in request order. When it exceeds the session's set budget, the region holding the most sets loses its last exercise first (ties: the later-requested region), so no region is dropped while another still has two or more exercises.

**Available Target Region Codes:**
- `UPPER_PUSH` - Chest, Triceps, Front/Side Delts
- `UPPER_PULL` - Lats, Biceps, Rear Delts, Traps, Upper Back
- `LOWER` - Quadriceps, Hamstrings, Glutes, Calves
- `ARMS` - Biceps, Triceps, Forearms
- `CORE` - Abs, Obliques
- `FULL_BODY` - The whole-body day. Valid only on its own: combining it with any other region returns 422

There is no `CONDITIONING` region; it was removed, and sending it returns 422 like any unknown code.

**Available Equipment Type Codes:**
- `BARBELL` - Barbell exercises
- `BODYWEIGHT` - Bodyweight exercises
- `CABLE` - Cable exercises
- `DUMBBELL` - Dumbbell exercises
- `KETTLEBELL` - Kettlebell exercises
- `MACHINE` - Machine exercises
- `TRX` - TRX suspension training exercises

**Available Training Style Codes:**
- `BODYBUILDING` - Bodybuilding-style exercises (default when no equipment or style filter is set)
- `FUNCTIONAL` - Functional training exercises (includes TRX, kettlebell, landmine, etc.)
- `OLYMPIC` - Olympic lifting exercises (cleans, snatches, etc.)
- `CALISTHENICS` - Calisthenics exercises (bodyweight skills such as dips, pull-ups, handstands)

Multiple codes may be sent in `training_styles`; an exercise qualifies if it is tagged with **any** of the requested styles.

**Available Movement Pattern Codes:**
- `PRESS` - Pressing movements
- `FLY` - Fly movements
- `DIP` - Dip movements
- `ROW` - Rowing movements
- `PULL` - Pulling movements

**Available Angle Codes:**
- `FLAT` - Flat angle
- `INCLINE` - Inclined angle
- `DECLINE` - Declined angle
- `VERTICAL` - Vertical angle
- `HORIZONTAL` - Horizontal angle

**Response (201 Created):**
```typescript
interface GenerateWorkoutResponse {
  data: GeneratedSessionResource;
  message: "Draft workout session created successfully";
}

interface GeneratedSessionResource extends WorkoutSessionResource {
  is_auto_generated: boolean;           // true for auto-generated sessions
  status: 'draft' | 'active' | 'completed' | 'cancelled';
  replaced_session_id: number | null;   // ID of session this replaced (null for first generation)
  rationale: string | null;             // explanation of the workout selection
}
```

**Error Responses:**

- **422 Unprocessable Entity:** User profile incomplete
  ```typescript
  {
    message: "Please complete your profile before generating workouts."
  }
  // OR
  {
    message: "Please set your fitness goal in your profile."
  }
  // OR
  {
    message: "Please set your training experience level in your profile."
  }
  ```

- **422 Unprocessable Entity:** No exercises available
  ```typescript
  {
    message: "No exercises available matching the specified criteria"
  }
  ```

- **422 Unprocessable Entity:** `duration_minutes` is not on the menu
  ```typescript
  {
    message: "Duration must be one of: 30, 45, 60, 90, 120 minutes.",
    errors: {
      duration_minutes: ["Duration must be one of: 30, 45, 60, 90, 120 minutes."]
    }
  }
  ```

- **422 Unprocessable Entity:** `FULL_BODY` combined with other regions
  ```typescript
  {
    message: "Full Body is requested on its own: it cannot be combined with other target regions.",
    errors: {
      target_regions: ["Full Body is requested on its own: it cannot be combined with other target regions."]
    }
  }
  ```

**Example Request:**
```json
{
  "target_regions": ["UPPER_PUSH"],
  "equipment_types": ["MACHINE"],
  "duration_minutes": 45
}
```

**Notes:**
- Creates a session with `status: draft` and `performed_at: null`
- The session is stored in the database with all exercises
- User can modify exercises using standard exercise management endpoints before confirming
- Call regenerate endpoint to cancel this draft and create a new one
- **Session length:** `duration_minutes` picks the session's Tier, and the Tier decides how many of the day's exercises are included:
  - `30` → Express: the day's core exercises only
  - `45`, `60` → Standard: core plus secondary exercises
  - `90`, `120` → Extended: every exercise, plus one extra set on the first two core exercises (120 adds nothing beyond 90)
- The exercise count comes from the day type and the Tier, not from the fitness goal. The goal shapes reps and rest.

---

### Confirm Draft Workout Session
```
POST /api/workout-sessions/{session}/confirm
```
*Requires authentication (owner only)*

Confirms a draft workout session and starts the workout. Sets `status` to `active` and sets `performed_at` to current timestamp.

**URL Parameters:**
- `session` (required) - ID of the draft workout session

**Request Body:** None

**Response (200 OK):**
```typescript
interface ConfirmWorkoutResponse {
  data: GeneratedSessionResource;
  message: "Workout session confirmed and started successfully";
}
```

**Error Responses:**

- **422 Unprocessable Entity:** Session is not in draft status
  ```typescript
  {
    message: "Only draft sessions can be confirmed"
  }
  ```

- **403 Forbidden:** User does not own the session
  ```typescript
  {
    message: "Unauthorized"
  }
  ```

**Typical Flow:**
1. Call `POST /workout-sessions/generate` with preferences to create draft session
2. Display session exercises to user (full session resource returned)
3. User can optionally modify exercises using:
   - `POST /workout-sessions/{id}/exercises` - Add exercise
   - `PUT /workout-sessions/{id}/exercises/{exerciseId}` - Update exercise
   - `DELETE /workout-sessions/{id}/exercises/{exerciseId}` - Remove exercise
   - `POST /workout-sessions/{id}/exercises/reorder` - Reorder exercises
4. If user wants different exercises, call `POST /workout-sessions/{id}/regenerate`
5. When user approves, call `POST /workout-sessions/{id}/confirm` to start the workout

---

### Regenerate Draft Workout Session
```
POST /api/workout-sessions/{session}/regenerate
```
*Requires authentication (owner only)*

Cancels the current draft session and generates a new one with optionally different preferences. Links the new session to the old one via `replaced_session_id` for tracking purposes.

**URL Parameters:**
- `session` (required) - ID of the draft workout session to regenerate

**Request Body:**
```typescript
interface RegenerateWorkoutRequest {
  target_regions?: string[];           // optional - defaults to a Full Body day if not provided. FULL_BODY is valid only on its own (422 when combined with other regions)
  equipment_types?: string[];          // optional, array of equipment codes. Multiple values use OR logic.
  movement_patterns?: string[];        // optional
  angles?: string[];                   // optional
  training_styles?: string[];          // optional, array of training style codes. Multiple values use OR logic. Defaults to ["BODYBUILDING"] only when neither equipment_types nor training_styles is provided.
  duration_minutes?: 30 | 45 | 60 | 90 | 120;  // optional, menu values only; uses profile workout_duration_minutes if not provided
}
```

**Filter semantics:** Same as [Generate Draft Workout Session](#generate-draft-workout-session) — OR within each array field, AND across fields. `duration_minutes` has the same menu, defaults and 422 as Generate, and `target_regions` the same day types and the same 422 for `FULL_BODY` combined with other regions. There is no difficulty parameter.

**Response (201 Created):**
```typescript
interface RegenerateWorkoutResponse {
  data: GeneratedSessionResource;      // New session with replaced_session_id set
  message: "New workout session generated successfully";
}
```

**Error Responses:**

- **422 Unprocessable Entity:** Session is not in draft status
  ```typescript
  {
    message: "Only draft sessions can be regenerated"
  }
  ```

- **403 Forbidden:** User does not own the session
  ```typescript
  {
    message: "Unauthorized"
  }
  ```

---

### Get Session Details
```
GET /api/workout-sessions/{session}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface SessionDetailResponse {
  data: {
    id: number;
    user_id: number;
    workout_template_id: number | null;
    performed_at: string | null;  // ISO 8601, null for draft sessions
    completed_at: string | null;
    status: 'draft' | 'active' | 'completed' | 'cancelled';
    rationale: string | null;
    is_auto_generated: boolean;
    replaced_session_id: number | null;
    notes: string | null;         // same value as `rationale`
    exercises: SessionExerciseDetail[];
    progress: SessionProgress;
    created_at: string;
    updated_at: string;
  };
}

interface SessionExerciseDetail {
  session_exercise: WorkoutSessionExerciseResource;
  logged_sets: SetLogResource[];
  previous_sets: SetLogResource[];  // From last completed session
  is_completed: boolean;
}

interface SessionProgress {
  total_exercises: number;
  completed_exercises: number;
  progress_percent: number;  // 0-100
}
```

---

### Complete Workout Session
```
POST /api/workout-sessions/{session}/complete
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface CompleteSessionRequest {
  notes?: string;  // optional, max 1000 chars
}
```

**Response:**
```typescript
interface CompleteSessionResponse {
  data: WorkoutSessionResource;
  message: "Workout completed! Great job! 💪";
  new_prs: NewPrResource[];  // Personal records set in this session vs. all prior completed sessions (empty if none)
}

interface NewPrResource {
  exercise_id: number;
  exercise_name: string;
  pr_type: 'weight' | 'reps';
  previous_best: number;  // 0 if first time logging this exercise in completed sessions
  new_best: number;       // Session max weight (kg) or max single-set reps, depending on pr_type
}
```

---

### Cancel Workout Session
```
DELETE /api/workout-sessions/{session}/cancel
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface CancelSessionResponse {
  message: "Workout cancelled successfully";
}
```

**Note:** This deletes all set logs and the session itself.

---

### Log a Set
```
POST /api/workout-sessions/{session}/sets
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface LogSetRequest {
  exercise_id: number;    // required, must exist
  set_number: number;     // required, min 1
  weight: number;         // required, min 0 - in the user's stored unit_system (lbs if imperial, kg if metric); converted and stored as kg
  reps: number;           // required, min 0
  rest_seconds?: number;  // optional, min 0
}
```

**Response (201 Created):**
```typescript
interface LogSetResponse {
  data: SetLogResource;
  message: "Set logged successfully";
}
```

---

### Update a Set
```
PUT /api/workout-sessions/{session}/sets/{setLog}
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface UpdateSetRequest {
  weight: number;  // required, min 0 - in the user's stored unit_system (lbs if imperial, kg if metric); converted and stored as kg
  reps: number;    // required, min 0
}
```

**Response:**
```typescript
interface UpdateSetResponse {
  data: SetLogResource;
  message: "Set updated successfully";
}
```

---

### Delete a Set
```
DELETE /api/workout-sessions/{session}/sets/{setLog}
```
*Requires authentication (owner only)*

**Response:**
```typescript
interface DeleteSetResponse {
  message: "Set deleted successfully";
}
```

**Note:** Only the last set for an exercise can be deleted.

---

### Add Exercise to Session
```
POST /api/workout-sessions/{session}/exercises
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface AddSessionExerciseRequest {
  exercise_id: number;       // required, must exist
  order?: number;            // optional, min 0, defaults to end
  target_sets?: number;      // optional, min 1, defaults to 3
  min_target_reps?: number;  // optional, min 1, defaults to 8
  max_target_reps?: number;  // optional, min 1, defaults to 12, must be >= min_target_reps
  target_weight?: number;    // optional, min 0, defaults to 0 - in the user's stored unit_system (lbs if imperial, kg if metric); converted and stored as kg
  rest_seconds?: number;     // optional, min 0, uses exercise default
}
```

**Response (201 Created):**
```typescript
interface AddSessionExerciseResponse {
  data: WorkoutSessionExerciseResource;
  message: "Exercise added to session successfully";
}
```

---

### Update Session Exercise
```
PUT /api/workout-sessions/{session}/exercises/{exercise}
```
*Requires authentication (owner only)*

**Note:** `{exercise}` is the `WorkoutSessionExercise` ID.

**Request Body:**
```typescript
interface UpdateSessionExerciseRequest {
  order?: number;            // optional, min 0
  target_sets?: number;      // optional, min 1
  min_target_reps?: number;  // optional, min 1
  max_target_reps?: number;  // optional, min 1, must be >= min_target_reps
  target_weight?: number;    // optional, min 0 - in the user's stored unit_system (lbs if imperial, kg if metric); converted and stored as kg
  rest_seconds?: number;     // optional, min 0
}
```

**Response:**
```typescript
interface UpdateSessionExerciseResponse {
  data: WorkoutSessionExerciseResource;
  message: "Exercise updated successfully";
}
```

---

### Remove Exercise from Session
```
DELETE /api/workout-sessions/{session}/exercises/{exercise}
```
*Requires authentication (owner only)*

**Note:** Also deletes all associated set logs for this exercise.

**Response:**
```typescript
interface RemoveSessionExerciseResponse {
  message: "Exercise removed from session successfully";
}
```

---

### Reorder Session Exercises
```
POST /api/workout-sessions/{session}/exercises/reorder
```
*Requires authentication (owner only)*

**Request Body:**
```typescript
interface ReorderSessionExercisesRequest {
  exercise_ids: number[];  // Array of WorkoutSessionExercise IDs in desired order
}
```

**Response:**
```typescript
interface ReorderSessionExercisesResponse {
  data: WorkoutSessionExerciseResource[];
  message: "Exercises reordered successfully";
}
```

---

### Double Progression Contract

The session payload contains two different pieces of guidance and they should be used differently in the frontend:

- `previous_sets`: actual set logs from the user's previous completed session for that exercise
- `session_exercise` targets:
  - For weighted exercises (`progression_mode = double_progression`): `target_sets`, `min_target_reps`, `max_target_reps`, `target_weight`
  - For bodyweight/TRX/band exercises (`progression_mode = total_reps`): `target_sets`, `total_reps_previous`, `total_reps_target`

Frontend behavior:

1. Prefill input fields (`weight`, `reps`) from `previous_sets` whenever available.
2. Use session targets as goal badges/instructions:
   - `double_progression`: show rep range + goal weight
   - `total_reps`: show total reps target (`last: N`, `goal: N+1`)
3. If there are more sets than available `previous_sets`, prefill extra sets with `target_weight` and `min_target_reps`.
4. If no `previous_sets` exist:
   - `double_progression`: prefill with `target_weight` and `min_target_reps`
   - `total_reps`: prefill reps with 0 (or empty), and display total reps target when available

Progression behavior:

- The previous completed working (non-deload) session is judged once, set by set, against each set's **Logged Range**: the `min_target_reps`–`max_target_reps` of the session exercise it was logged against (the default range for the exercise when that row stored none), not against today's range.
- Weight increases one equipment step only when every set reached the top of its Logged Range, with the weight held across each row's sets. The same verdict sets `progression_status`, so the status and `target_weight` never disagree.
- Otherwise, the target weight stays at the previous working weight.
- Before the first completed working session of an exercise, the target weight is the one typed into the plan the session was started from. Without one, and always in a generated plan or a Smart Workout, it is an estimate from the user's profile.
- In a deload session (`is_deload: true`) the target weight is the previous working weight, never raised, and `target_weight_lowered` is `null`.

`progression_status` values (on `WorkoutSessionExerciseResource`):

- `no_history`: user has no completed working session logs for this exercise yet, and nobody typed a weight for it into the plan. `target_weight` is an estimate.
- `below_min`: at least one set in the previous completed session was below its Logged Range's minimum.
- `working`: previous session did not progress, but all sets met their Logged Range's minimum. Always the value in a deload session that has history, and for an exercise with no history yet whose weight was typed into the plan (`previous_sets` is then empty).
- `ready`: every set in the previous completed session reached the top of its Logged Range, so the weight has increased.

`progression_mode` values (on `WorkoutSessionExerciseResource`):

- `double_progression`: weighted progression with rep range and target weight.
- `total_reps`: bodyweight progression using summed reps from last completed session.

---

## Nutrition

Nutrition is Deficit, Fit Nation's nutrition tracker, opened inside the app from the Profile tab (issue #160). The app shows the **Nutrition** row while `GET /api/user` answers `nutrition: true`. A tap asks this server for a one-time login link, and the app opens it in its Nutrition screen, so the member never sees a login screen. Deficit makes the member's account on their first tap.

**Who can open it** (issue #163): a user whose partner is active and has Nutrition turned on, a checkbox an admin sets on the partner form (the House Partner's covers everyone who joined without a gym, and the admin accounts, which have no partner), and whose `access_source` is not `none`, whether or not subscriptions are enforced (`config/nutrition.php`). A tick or untick shows in `nutrition` on the user's next `GET /api/user`, with no deploy.

### Open Nutrition
```
POST /api/nutrition/open
```
*Requires authentication and a subscription. Throttled to 10 requests per minute per user (`429` beyond).*

Checks that the member can open Nutrition, then asks Deficit for their login link. No request body. The link works once, for 60 seconds. Add the phone's look when opening it: `&theme=light` or `&theme=dark`.

**Response `200`:**
```json
{
  "url": "https://deficit.fitnation.mk/fitnation/login?code=…"
}
```

**Errors:**

| Status | `code` | Meaning |
|--------|--------|---------|
| `403` | `subscription_required` | The paywall: the user has no access. |
| `403` | `nutrition_unavailable` | The user can't open Nutrition: their partner doesn't offer it, or no access source. Deficit isn't asked. |
| `503` | `nutrition_failed` | Deficit couldn't be reached or refused, or the server has no `DEFICIT_URL` or `NUTRITION_LINK_SECRET`. Show "Nutrition isn't available right now." with Try again. |
| `429` | — | Throttled. |

Deficit gets the user's ID, name ("Member" when it's empty), email, and from the profile the gender, height in centimetres, weight in kilograms (both as stored, whatever the Unit System), fitness goal and workout length. It uses them once, to make the account and fill in its welcome screens.

**Deleting an account** (`DELETE /api/user`) also tells Deficit, from a queued job, so the account Nutrition made goes too.

---

## Complete TypeScript Definitions

### Enums and Constants

```typescript
// Fitness Goal
type FitnessGoal = 'fat_loss' | 'muscle_gain' | 'strength' | 'general_fitness';

// Gender
type Gender = 'male' | 'female' | 'other';

// Training Experience
type TrainingExperience = 'beginner' | 'intermediate' | 'advanced';

// Unit System (see Unit System section under User Profile)
type UnitSystem = 'metric' | 'imperial';

// Strength Level
type StrengthLevel = 'BEGINNER' | 'INTERMEDIATE' | 'ADVANCED';

// Balance Level
type BalanceLevel = 'EXCELLENT' | 'GOOD' | 'FAIR' | 'NEEDS_IMPROVEMENT';

// Trend Direction
type TrendDirection = 'up' | 'down' | 'same';

// Body Region
type BodyRegion = 'upper' | 'lower' | 'core';

// Day of Week (for planner)
// 0 = Monday, 1 = Tuesday, ..., 6 = Sunday
type DayOfWeek = 0 | 1 | 2 | 3 | 4 | 5 | 6;
```

### Resource Interfaces

```typescript
// ============================================
// USER RESOURCES
// ============================================

interface UserResource {
  id: number;
  name: string;
  email: string;
  profile_photo: string;  // Full URL
  profile: UserProfileResource | null;
  partner: UserPartner | null;
  onboarding_completed_at: string | null;  // ISO 8601
  email_verified_at: string | null;        // ISO 8601
  push_enabled: boolean;                   // global push switch — see Notifications
  entitlements: Entitlement[];             // active entitlements — source of truth for access
  subscription: SubscriptionSummary;       // supplementary subscription detail (see below)
  nutrition: boolean;                      // can open Nutrition: shows its row (see Nutrition)
  created_at: string;                      // ISO 8601
  updated_at: string;                      // ISO 8601
}

// Currently the only entitlement; gate app access on its presence.
type Entitlement = 'app_access';

interface SubscriptionSummary {
  status: SubscriptionStatus | null;   // null if the user has never had a subscription
  expires_at: string | null;           // ISO 8601 — when the current period ends
  is_trial: boolean;                    // true while in an active trial period
  is_sponsored_by_gym: boolean;         // true when the user's gym covers access
  grace_period_ends_at: string | null;  // ISO 8601 — until-date of free access (either kind); may be in the past
  free_access_kind: FreeAccessKind | null; // why the user has (or had) free access; null when grace_period_ends_at is null
  access_source: AccessSource;          // why the user may use the app, read ignoring enforcement
  enforced: boolean;                    // whether subscriptions are enforced (SUBSCRIPTIONS_ENFORCED)
  signup_trial_days: number;            // configured Signup Trial length in days; 0 = no Signup Trial
}

type FreeAccessKind =
  | 'signup_trial'   // the free days every new user gets once, when onboarding completes
  | 'complimentary'; // access an admin granted by hand (also the launch grace)

type AccessSource =
  | 'subscribed' | 'trial' | 'cancelled' | 'billing_issue' | 'paused'  // a subscription that grants access ('trial' = store trial)
  | 'sponsored'      // the user's gym pays
  | 'signup_trial'   // free_access_kind 'signup_trial', grace_period_ends_at still ahead
  | 'complimentary'  // free_access_kind 'complimentary', grace_period_ends_at still ahead
  | 'none';          // nothing grants access — who the paywall stops once enforced

type SubscriptionStatus =
  | 'active'
  | 'cancelled'
  | 'expired'
  | 'billing_issue'
  | 'paused';

interface UserProfileResource {
  fitness_goal: FitnessGoal | null;
  age: number | null;
  gender: Gender | null;
  height: number | null;              // in unit_system (cm if metric, whole inches if imperial) - already formatted, no conversion needed
  weight: number | null;              // in unit_system (kg if metric, lbs rounded to nearest 0.5 if imperial) - already formatted, no conversion needed
  unit_system: UnitSystem | null;     // 'metric' or 'imperial' - use as the display label for height/weight
  training_experience: TrainingExperience | null;
  training_days_per_week: number | null;  // 1-7
  split_focus: SplitFocus | null;     // null means the member has never chosen; programs are built Balanced
  workout_duration_minutes: WorkoutDuration | null;  // 30 | 45 | 60 | 90 | 120
}

interface UserPartner {
  id: number;
  name: string;
  slug: string;
  visual_identity: PartnerVisualIdentityResource | null;
  paywall_offering_id: string | null;  // RevenueCat offering the paywall shows, e.g. "discount-30" (Paywall Discount); null = the default offering
}

// ============================================
// PARTNER RESOURCES
// ============================================

interface PartnerListResource {
  id: number;
  name: string;
  slug: string;
  visual_identity: PartnerVisualIdentityResource | null;
}

interface PartnerVisualIdentityResource {
  // Core branding
  primary_color: string | null;
  secondary_color: string | null;
  logo: string;  // Full URL
  font_family: string | null;
  
  // Essential colors
  background_color: string | null;
  card_background_color: string | null;
  text_primary_color: string | null;
  text_secondary_color: string | null;
  text_on_primary_color: string | null;
  
  // Semantic colors
  success_color: string | null;
  warning_color: string | null;
  danger_color: string | null;
  
  // Optional styling
  accent_color: string | null;
  border_color: string | null;
  background_image: string;  // Full URL
  
  // Dark mode colors
  primary_color_dark: string | null;
  secondary_color_dark: string | null;
  background_color_dark: string | null;
  card_background_color_dark: string | null;
  text_primary_color_dark: string | null;
  text_secondary_color_dark: string | null;
  text_on_primary_color_dark: string | null;
  success_color_dark: string | null;
  warning_color_dark: string | null;
  danger_color_dark: string | null;
  accent_color_dark: string | null;
  border_color_dark: string | null;
}

// ============================================
// EXERCISE RESOURCES
// ============================================

interface ExerciseResource {
  id: number;
  category: CategoryResource | null;
  muscle_groups: MuscleGroupResource[] | null;
  primary_muscle_groups: MuscleGroupResource[] | null;
  secondary_muscle_groups: MuscleGroupResource[] | null;
  name: string;
  description: string | null;
  muscle_group_image: string | null;  // Full URL
  image: string | null;               // Full URL
  video: string | null;               // Full URL
  default_rest_sec: number;
  angle?: AngleResource | null;                    // Optional: loaded via relationship
  movement_pattern?: MovementPatternResource | null;  // Optional: loaded via relationship
  target_region?: TargetRegionResource | null;     // Optional: loaded via relationship. Never present on an exercise reached through a workout session.
  equipment_type?: EquipmentTypeResource | null;   // Optional: loaded via relationship
  created_at: string;
  updated_at: string;
}

interface ExerciseHistoryResource {
  exercise_id: number;
  exercise_name: string;
  stats: ExerciseHistoryStats;
  performance_data: PerformanceDataPoint[];
}

interface ExerciseHistoryStats {
  current_weight: number;      // Most recent weight used (kg)
  best_weight: number;         // Highest weight ever used (kg)
  current_best_set_reps: number; // Best single-set reps from most recent session
  best_set_reps: number;       // All-time best single-set reps
  total_sessions: number;      // Total number of completed sessions
  first_session_date: string | null; // ISO date string (YYYY-MM-DD)
  last_session_date: string | null; // ISO date string (YYYY-MM-DD)
}

interface PerformanceDataPoint {
  date: string;                // ISO date string (YYYY-MM-DD)
  session_id: number;          // Workout session ID
  weight: number;              // Best/max weight used in that session (kg)
  best_set_reps: number;       // Highest reps in a single set for that session
  reps: number;                // Total reps across all sets
  volume: number;              // Total volume = sum of (weight × reps)
  sets: number;                // Number of sets performed
}

interface CategoryResource {
  id: number;
  type: 'workout';
  name: string;  // Equipment type name (e.g., "Bodyweight", "Dumbbell", "Barbell")
  slug: string;  // Equipment type slug (e.g., "bodyweight", "dumbbell", "barbell")
  display_order: number;
  icon: string | null;  // Emoji icon
  color: string | null;  // Hex color
  created_at: string;
  updated_at: string;
  exercises?: ExerciseResource[];  // Only present when loaded via relationship
}

// Available category slugs:
type CategorySlug = 
  | 'bodyweight'
  | 'dumbbell'
  | 'barbell'
  | 'machine-plate-loaded'
  | 'machine-cable'
  | 'cable'
  | 'bands'
  | 'trx';

interface MuscleGroupResource {
  id: number;
  name: string;  // e.g., "Chest", "Biceps", "Quadriceps"
  body_region: BodyRegion;
  is_primary?: boolean;  // Only present when loaded via exercise relationship
  created_at: string;
  updated_at: string;
}

// Available muscle groups (17 total):
// Upper: Chest, Lats, Upper Back, Lower Back, Front Delts, Side Delts, 
//        Rear Delts, Traps, Biceps, Triceps, Forearms
// Lower: Quadriceps, Hamstrings, Glutes, Calves
// Core:  Abs, Obliques

// ============================================
// EXERCISE CLASSIFICATION RESOURCES
// ============================================

interface MovementPatternResource {
  id: number;
  code: string;              // e.g., "PRESS", "FLY", "ROW", "SQUAT"
  name: string;              // e.g., "Press", "Fly", "Row", "Squat"
  display_order: number;
}

interface TargetRegionResource {
  id: number;
  code: string;              // e.g., "UPPER_PUSH", "UPPER_PULL", "LOWER"
  name: string;              // e.g., "Upper Push", "Upper Pull", "Lower Body"
  display_order: number;
}

interface EquipmentTypeResource {
  id: number;
  code: string;              // e.g., "BARBELL", "DUMBBELL", "MACHINE"
  name: string;              // e.g., "Barbell", "Dumbbell", "Machine"
  display_order: number;
}

interface AngleResource {
  id: number;
  code: string;              // e.g., "FLAT", "INCLINE", "DECLINE"
  name: string;              // e.g., "Flat", "Incline", "Decline"
  display_order: number;
}

// ============================================
// PLAN RESOURCES
// ============================================

interface PlanResource {
  id: number;
  user_id: number | null;
  partner_id: number | null;
  name: string;
  description: string | null;
  cover_image: string | null;  // Full URL to cover image, or null if not set
  is_active: boolean;
  is_auto_generated: boolean;
  type: 'routine' | 'program';
  duration_weeks: number | null;  // For program type only
  workout_templates: WorkoutTemplateResource[] | null;
  created_at: string;
  updated_at: string;
}

// Plan Type Details:
// - 'routine': Flexible workout collection (repeatable, no duration/progress tracking)
//   - User-owned: user_id set, partner_id null (full CRUD)
//   - Partner-provided: partner_id set, user_id null (browsable, start workouts directly)
// - 'program': Structured workout plan with duration and progress tracking
//   - Partner-provided: partner_id set, user_id null (browsable, clone to start)
//   - User-owned: user_id set, partner_id null (cloned from library, toggle active only)

// ============================================
// WORKOUT TEMPLATE RESOURCES
// ============================================

interface WorkoutTemplateResource {
  id: number;
  plan_id: number;
  name: string;
  description: string | null;
  day_of_week: DayOfWeek | null;
  week_number: number;     // For programs: which week (1-52)
  order_index: number;     // For programs: sequence order (0+)
  plan: PlanResource | null;
  exercises: TemplateExercise[] | null;
  created_at: string;
  updated_at: string;
}

interface TemplateExercise {
  id: number;  // Exercise ID
  name: string;
  description: string;
  image: string | null;  // Full URL
  video: string | null;  // Full URL
  muscle_group_image: string | null;  // Full URL
  default_rest_sec: number;
  category: CategoryResource | null;
  muscle_groups: MuscleGroupResource[];
  pivot: TemplateExercisePivot;
}

interface TemplateExercisePivot {
  id: number;              // WorkoutTemplateExercise ID (pivot record)
  order: number;
  target_sets: number | null;
  min_target_reps: number | null;
  max_target_reps: number | null;
  target_weight: number | null;  // in the reading user's unit_system (lbs rounded to nearest 5 if imperial) - converted on read and on write; see Unit System
  rest_seconds: number | null;
}

// ============================================
// WORKOUT SESSION RESOURCES
// ============================================

// Every endpoint returning a workout session returns this same shape — a full
// Session Detail. There is no reduced variant: /today, /start, /complete,
// /{session}, and all three workout-generator endpoints agree.
interface WorkoutSessionResource {
  id: number;
  user_id: number;
  workout_template_id: number | null;
  performed_at: string | null;          // ISO 8601, null for draft sessions
  completed_at: string | null;
  status: 'draft' | 'active' | 'completed' | 'cancelled';
  rationale: string | null;             // explanation of the workout selection
  is_auto_generated: boolean;
  replaced_session_id: number | null;   // session this replaced (null for first generation)
  notes: string | null;                 // same value as `rationale`
  exercises: SessionExerciseDetail[];   // see SessionDetailResponse below
  progress: SessionProgress;            // see SessionDetailResponse below
  created_at: string;
  updated_at: string;
}

interface WorkoutSessionCalendarResource {
  id: number;
  date: string;                       // YYYY-MM-DD
  completed: boolean;
  workout_template_id: number | null;
  workout_name: string | null;
  duration_minutes: number | null;
}

interface WorkoutSessionExerciseResource {
  id: number;  // WorkoutSessionExercise ID
  workout_session_id: number;
  exercise_id: number;
  exercise: ExerciseResource | null;
  order: number;
  progression_mode: 'double_progression' | 'total_reps';
  target_sets: number | null;
  min_target_reps: number | null;
  max_target_reps: number | null;
  progression_status: 'no_history' | 'below_min' | 'working' | 'ready';
  target_weight: number | null;  // in the user's unit_system (lbs rounded to nearest 5 if imperial) - always kg internally
  total_reps_previous: number | null;
  total_reps_target: number | null;
  rest_seconds: number | null;
  created_at: string;
  updated_at: string;
}

interface SetLogResource {
  id: number;
  workout_session_id: number;
  exercise_id: number;
  set_number: number;
  weight: number;  // in the user's unit_system (lbs rounded to nearest 5 if imperial) - always kg internally
  reps: number;
  rest_seconds: number | null;
  created_at: string;
  updated_at: string;
}

// ============================================
// FITNESS METRICS RESOURCES
// ============================================

interface FitnessMetrics {
  strength_score: {
    current: number;
    level: StrengthLevel;
    recent_gain: number;
    gain_period: 'last_30_days';
  };
  strength_balance: {
    percentage: number;
    level: BalanceLevel;
    recent_change: number;
    muscle_groups: Record<string, number>;  // Muscle name -> percentage
  };
  weekly_progress: {
    percentage: number;
    trend: TrendDirection;
    current_week_workouts: number;
    previous_week_workouts: number;
  };
}
```

---

## Error Responses

### 401 Unauthorized
```typescript
interface UnauthorizedError {
  message: "Unauthenticated.";
}
```

### 403 Forbidden
```typescript
interface ForbiddenError {
  message: "Unauthorized";
}
// or
interface ForbiddenError {
  message: "Only system administrators can update exercises.";
}
// or
interface ForbiddenError {
  message: "Exercise does not belong to this session.";
}
```

#### Subscription required
Returned by every subscription-gated endpoint when the authenticated user has no active entitlement. The `code` field lets the app reliably distinguish this from other 403s and route the user to the paywall.

```typescript
interface SubscriptionRequiredError {
  message: "Subscription required.";
  code: "subscription_required";
}
```

When you receive this, re-read `GET /api/user` to confirm the user's `entitlements` and present the paywall. See [Subscriptions & Entitlements](#subscriptions--entitlements).

### 404 Not Found
```typescript
interface NotFoundError {
  message: string;  // e.g., "No query results for model [App\\Models\\Exercise] 123"
}
```

### 422 Validation Error
```typescript
interface ValidationError {
  message: "The given data was invalid.";
  errors: Record<string, string[]>;
}

// Example:
{
  message: "The given data was invalid.",
  errors: {
    name: ["The name field is required."],
    email: ["The email has already been taken."],
    category_id: ["The selected category must be a workout category."]
  }
}
```

---

## API Quick Reference

### Authentication & Partners
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/partners` | List active partners (for registration dropdown) |
| POST | `/api/register` | Register new user with partner_id |
| POST | `/api/email/verification-notification` | Resend verification email (auth required) |
| POST | `/api/login` | Login user |
| POST | `/api/logout` | Logout user |

### User & Profile
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/user` | Get current user |
| GET | `/api/profile` | Get user profile |
| PUT/PATCH | `/api/profile` | Update profile |
| DELETE | `/api/profile/photo` | Delete profile photo |
| GET | `/api/user/fitness-metrics` | Get fitness metrics |
| POST | `/api/onboarding/complete` | Complete onboarding and generate welcome plan |

### Exercises
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/exercises` | List all exercises |
| GET | `/api/exercises/{id}` | Get single exercise |
| GET | `/api/exercises/{id}/history` | Get exercise performance history |
| POST | `/api/exercises` | Create exercise (admin) |
| PUT/PATCH | `/api/exercises/{id}` | Update exercise (admin) |
| DELETE | `/api/exercises/{id}` | Delete exercise (admin) |

### Muscle Groups
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/muscle-groups` | List muscle groups |
| GET | `/api/muscle-groups/{id}` | Get muscle group |

### Categories
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/categories` | List all categories |
| GET | `/api/categories/{id}` | Get single category |

### Exercise Classifications
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/movement-patterns` | List movement patterns |
| GET | `/api/target-regions` | List target regions |
| GET | `/api/equipment-types` | List equipment types |
| GET | `/api/angles` | List angles |

### Plans (Generic)
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/plans` | List user's custom plans |
| GET | `/api/plans/{id}` | Get single custom plan |
| POST | `/api/plans` | Create custom plan |
| POST | `/api/plans/regenerate` | Regenerate personalized program from profile |
| PUT/PATCH | `/api/plans/{id}` | Update custom plan |
| DELETE | `/api/plans/{id}` | Delete custom plan |

### Routines
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/custom-plans` | List user's routines |
| GET | `/api/custom-plans/{id}` | Get single routine |
| POST | `/api/custom-plans` | Create routine |
| PUT | `/api/custom-plans/{id}` | Update routine |
| DELETE | `/api/custom-plans/{id}` | Delete routine |
| GET | `/api/routines` | List partner browsable routines |
| GET | `/api/routines/{routine}` | Get single browsable routine |

### Programs
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/programs` | List user's cloned programs |
| GET | `/api/programs/library` | Browse partner library programs |
| GET | `/api/programs/{id}` | Get single program |
| PATCH | `/api/programs/{id}` | Toggle program active status |
| DELETE | `/api/programs/{id}` | Delete cloned program |
| POST | `/api/programs/{id}/clone` | Clone library program |
| GET | `/api/programs/{id}/next-workout` | Get next workout in program |

### Workout Templates
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/workout-templates` | List templates |
| GET | `/api/workout-templates/{id}` | Get template |
| POST | `/api/workout-templates` | Create template |
| PUT/PATCH | `/api/workout-templates/{id}` | Update template |
| DELETE | `/api/workout-templates/{id}` | Delete template |
| POST | `/api/workout-templates/{id}/exercises` | Add exercise |
| PUT | `/api/workout-templates/{id}/exercises/{exerciseId}` | Update exercise |
| DELETE | `/api/workout-templates/{id}/exercises/{exerciseId}` | Remove exercise |
| POST | `/api/workout-templates/{id}/order` | Reorder exercises |

### Workout Planner
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/planner/weekly` | Get weekly planner |
| POST | `/api/planner/assign` | Assign template to day |
| POST | `/api/planner/unassign` | Unassign template |

### Workout Sessions
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/workout-sessions/calendar?start_date=&end_date=` | Get calendar view |
| GET | `/api/workout-sessions/today` | Get today's workout |
| POST | `/api/workout-sessions/start` | Start session from template |
| POST | `/api/workout-sessions/generate` | Generate draft workout |
| POST | `/api/workout-sessions/{id}/confirm` | Confirm draft session |
| POST | `/api/workout-sessions/{id}/regenerate` | Regenerate draft session |
| GET | `/api/workout-sessions/{id}` | Get session details |
| POST | `/api/workout-sessions/{id}/complete` | Complete session |
| DELETE | `/api/workout-sessions/{id}/cancel` | Cancel session |
| POST | `/api/workout-sessions/{id}/sets` | Log set |
| PUT | `/api/workout-sessions/{id}/sets/{setId}` | Update set |
| DELETE | `/api/workout-sessions/{id}/sets/{setId}` | Delete set |
| POST | `/api/workout-sessions/{id}/exercises` | Add exercise |
| PUT | `/api/workout-sessions/{id}/exercises/{exerciseId}` | Update exercise |
| DELETE | `/api/workout-sessions/{id}/exercises/{exerciseId}` | Remove exercise |
| POST | `/api/workout-sessions/{id}/exercises/reorder` | Reorder exercises |

---

## Usage Examples

### Example: Complete Registration Flow

```typescript
// 1. Fetch active partners to populate the gym dropdown
const partnersResponse = await fetch('/api/partners', {
  headers: { 'Accept': 'application/json' }
});
const { data: partners } = await partnersResponse.json();
// Render partners as a dropdown: partners.map(p => ({ label: p.name, value: p.id }))

// 2. User selects a partner and fills in the registration form

// 3. Register with the selected partner_id
const registerResponse = await fetch('/api/register', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
  body: JSON.stringify({
    name: 'John Doe',
    email: 'john@example.com',
    password: 'password123',
    password_confirmation: 'password123',
    partner_id: 1  // ID from the partners list
  })
});
const { token, user } = await registerResponse.json();

// 4. Store the token and show a "check your email" screen
// user.email_verified_at will be null at this point
localStorage.setItem('auth_token', token);

// 5. The user taps the verification link in their email, which opens a browser.
//    The backend validates the link and shows a "Email Verified!" page.
//    The user then returns to the app.

// 6. On next app open / after user returns, check email_verified_at
const headers = {
  'Authorization': `Bearer ${token}`,
  'Content-Type': 'application/json',
  'Accept': 'application/json'
};
const userResponse = await fetch('/api/user', { headers });
const { user: freshUser } = await userResponse.json();

if (freshUser.email_verified_at) {
  // Proceed to onboarding / home screen
} else {
  // Show "waiting for verification" screen with option to resend
}
```

### Example: Start and Track a Workout

```typescript
// 1. Start session from template
const startResponse = await fetch('/api/workout-sessions/start', {
  method: 'POST',
  headers,
  body: JSON.stringify({ template_id: 1 })
});
const { data: session } = await startResponse.json();

// 2. Log sets as user completes them
await fetch(`/api/workout-sessions/${session.id}/sets`, {
  method: 'POST',
  headers,
  body: JSON.stringify({
    exercise_id: 1,
    set_number: 1,
    weight: 80,
    reps: 10
  })
});

// 3. Complete the workout
await fetch(`/api/workout-sessions/${session.id}/complete`, {
  method: 'POST',
  headers,
  body: JSON.stringify({ notes: 'Great workout!' })
});
```

### Example: Create a Complete Workout Plan

```typescript
// 1. Create a plan
const planResponse = await fetch('/api/plans', {
  method: 'POST',
  headers,
  body: JSON.stringify({
    name: 'My PPL Program',
    description: 'Push/Pull/Legs split',
    is_active: true
  })
});
const { data: plan } = await planResponse.json();

// 2. Create templates for each day
const pushTemplate = await fetch('/api/workout-templates', {
  method: 'POST',
  headers,
  body: JSON.stringify({
    plan_id: plan.id,
    name: 'Push Day',
    day_of_week: 0  // Monday
  })
});

// 3. Add exercises to template
await fetch(`/api/workout-templates/${pushTemplate.data.id}/exercises`, {
  method: 'POST',
  headers,
  body: JSON.stringify({
    exercise_id: 1,  // Bench Press
    target_sets: 4,
    min_target_reps: 8,
    max_target_reps: 12,
    target_weight: 80
  })
});
```

---

## Important Notes

1. **Day of Week Mapping**: 0 = Monday through 6 = Sunday
2. **Pivot IDs**: When managing exercises in templates/sessions, use the pivot record ID, not the exercise ID
3. **Set Deletion**: Only the last set for an exercise can be deleted
4. **Session Uniqueness**: Only one active (uncompleted) session per day per user
5. **Authorization**: Users can only access their own plans, templates, and sessions
6. **File Uploads**: Profile photos max 2MB, exercise images max 5MB, videos max 50MB, plan cover images max 5MB
7. **Weight Format**: Stored as decimals (kg internally). API responses return weights as JSON numbers, with trailing zeros stripped (`82.5`, not `"82.50"`).
8. **Unit System**: All weight/height fields are auto-converted for display and input based on the user's `unit_system` preference (`metric` or `imperial`) — see [Unit System](#unit-system). No client-side conversion math is needed; just label numbers using `unit_system`.

# Context

Glossary for the muscle-hustle domain. Terms only — no implementation detail.

## Workout Sessions

### Session Detail

A workout session resolved for the athlete performing it: the exercises it
holds, the sets logged against each, what the athlete did the last time they
trained that exercise, and what they are aiming for now.

Distinct from the session record itself, which holds only when the session
happened and how it went. A Session Detail is **derived** — asking for the same
session twice can legitimately give different answers, because an athlete's
history moves underneath it.

_Avoid_: session payload, session response.

### Session Exercise Detail

One exercise within a [Session Detail](#session-detail): the exercise, the
targets the athlete is working to, the sets they have logged against it, what
they did last time, and whether they are done with it.

The unit an athlete actually interacts with mid-workout — they work through a
session one Session Exercise Detail at a time. An exercise is **done** when the
number of sets logged against it reaches its target sets.

A session can carry the same exercise on more than one Session Exercise Detail
— a top set early and back-off sets later, or a superset repeat — so an
exercise does not identify one of these; the row does.

### Personal Record

A best an athlete beat in one session: the exercise, what kind of best it was,
the number that stood before and the number that beat it. Detected when a
session is completed, against that athlete's own completed sessions only.

Two kinds — a *weight* record and a *reps* record — but **one set**. Per
exercise, the session's sets that beat a prior best are gathered and the best
single one among them wins, judged by estimated one-rep max rather than by
load; only what *that* set beat is reported. So a session takes at most one of
each kind per exercise, and a set that beat both produces two records of one
performance. A heavy single and a light high-rep set are two performances, and
only the better one is celebrated.

An exercise with no history at all has no best to beat, so it records nothing:
a first-ever session is silent.

Like a [Session Detail](#session-detail), a Personal Record is **derived**,
never stored: nothing records that a record was ever set, so the same session
completed twice reports the same records twice.

_Avoid_: PR — it reads as pull request.

### Stuck Session

A workout session still `active` more than 24 hours after it started. Nobody
trains for a day, so it almost always means the app lost track of the session
— the athlete left without finishing or cancelling it. In code it is the query
scope `WorkoutSession::stuck()`.

The remedy is a super admin cancelling it from the session's admin page — the
same transition as the athlete's own cancel (logged sets are kept), recorded
as an [Admin Change](#admin-change). Only a Stuck Session may be cancelled
this way; a session someone is mid-workout on may not.

### Draft Session

A generated workout the athlete has been shown but not started. Starting it
makes it active; regenerating it makes it a [Swapped
Session](#swapped-session). One left for more than a day was abandoned, not
previewed: it no longer counts as a session in progress.

_Avoid_: preview, pending workout.

### Swapped Session

A Draft Session the athlete regenerated: cancelled, with the new draft pointing
back at it. It means "didn't like it", as opposed to every other cancel, which
means "gave up".

_Avoid_: regenerated session, replaced session.

## Fitness Metrics

### Completed Session

A workout session whose status is `completed`. The single definition — a session
carries both a status and a `completed_at` timestamp, and only the status
decides. Nothing derived from a user's training counts a session that is not
completed, however far through it they got. In code it is the one query scope
`WorkoutSession::completed()`, composed wherever a reader needs it.

_Avoid_: finished session, logged session.

### Strength Score

How strong a user is as a multiple of their own body weight: the sum of their
best estimated one-rep max per exercise over the last 30 days, divided by their
body weight, times 100.

Relative on purpose — an absolute total would rank every heavy user above every
light one. **Best per exercise**, not per set, so extra sets of the same lift
describe the same capability once rather than reading as extra strength.

A user with no recorded body weight has no Strength Score at all, because the
whole quantity is a ratio to it.

### Strength Balance

How evenly a user spreads training volume across the seventeen tracked muscle
groups over the last 30 days.

Two independent things, multiplied: **coverage**, the fraction of groups trained
at all, and **evenness**, how uniformly volume is split among the ones that
were. Neither carries the other — three groups trained perfectly evenly is not
balance, and nor is touching all seventeen while putting nine tenths of the
volume into one.

### Weekly Progress

A user's last **full** week of training measured against the week before it:
workouts, volume, time, and a day-by-day breakdown.

The week in progress is never the subject. Comparing a Tuesday against a
finished week would make the number fall every Monday and climb back by Sunday,
which says nothing about the user.

### Partner Cohort

The people at the same partner a user's [Strength Score](#strength-score) or
[Strength Balance](#strength-balance) is ranked against: same gender, same
training experience, within five years of age, and at least five
[Completed Sessions](#completed-session) in the last 30 days.

Fewer than ten such people is no cohort and produces no percentile at all,
rather than a percentile drawn from three gym-mates.

## Measurement

### Unit System

A user's preference for how measurements are shown to them and how they submit
them: `metric` or `imperial`. It is a **presentation and input preference**, not
a storage format — the same underlying measurement is the same value regardless
of which unit system reads it. Every user has one; metric is the default.

### Measured Field

A database column that holds a measurement, declared once against its
[Measurement Kind](#measurement-kind). A field's kind is a domain fact, not a
per-endpoint decision — both the read path and the write path derive from the
single declaration, which is what stops them disagreeing about the same column.

### Measurement Kind

What a [Measured Field](#measured-field) holds: a Training Weight, a Body
Weight, or a Height. The kind determines the canonical storage unit and the
imperial display step.

### Canonical Units

The single storage format for every measurement: **kilograms** for weight,
**centimetres** for height. Nothing persisted is ever in pounds or inches. When
a measurement is described without a unit anywhere in the domain, it is in
canonical units.

See [ADR-0001](docs/adr/0001-convert-units-at-the-http-boundary.md) for where
conversion happens and why.

### Training Weight

The load on an exercise — what a user lifts. Displayed in imperial to the
nearest **5 lbs**, because plates come in fixed increments and a training weight
of "138.9 lbs" is not a thing anyone can load onto a bar.

Distinct from [Body Weight](#body-weight) despite both being weights; they round
differently and are never interchangeable.

### Body Weight

A user's own mass, recorded on their profile. Displayed in imperial to the
nearest **0.5 lb** — finer than a [Training Weight](#training-weight), because
body-weight change is tracked over time and 5 lb granularity would erase the
signal.

### Target Weight

The [Training Weight](#training-weight) a user is aiming for on an exercise. Two
kinds exist and they behave differently:

- **Template target weight** — stored on the template's exercise row, edited
  directly by the user, and read back as stored.
- **Session target weight** — recomputed on every read from the user's latest
  completed session, which a stored value never outranks. Until there is one,
  it is the weight typed into the plan the session was started from, or
  progression's own estimate when nobody typed one. What a generated plan
  stores is that estimate, not a typed weight.

A typed weight belongs to its exercise: giving the row another exercise clears
it.

## Time

### Stored Clock

The clock every timestamp column is written in: the app timezone. A user's
own clock — their [Device](#device)'s, or the home timezone — is where their
day and week begin and end; the stored clock is where those bounds are
written before they meet the table, and where a stored value is read from
before it is placed in a user's day. In code, `App\Support\StoredClock` is
the one place that conversion happens, for queries and test fixtures alike.

_Avoid_: server time, UTC (the app timezone is not UTC).

## Notifications

### Device

One installation of the mobile app that a user is signed in on, able to receive
push notifications. A Device **is** an authenticated session: it exists only
while the API token it was registered under is valid, and revoking that token
ends the Device with it. A user may hold many Devices at once.

A Device knows the timezone its phone is set to. Anything the domain schedules
"at a local time" for a user reads it from their most recently seen Device; a
Device with no known timezone is treated as being in the app's home timezone.

A phone has one owner at a time: a [Push Token](#push-token) re-registered
under a different session moves to that session, and the Device it left is
gone.

_Avoid_: installation, push subscription, client.

### Old Build

A [Device](#device) running a production build of the app that is older than
the two newest production versions any Device reports. Preview and
development builds are never Old Builds, and neither is a Device that has not
reported its version. A user is on an Old Build when their most recently seen
Device is.

_Avoid_: outdated app, legacy version.

### Push Token

The address a [Device](#device) can be reached at, issued by the push relay and
opaque to the domain. A token is not stable — the same Device may be re-issued
one — and a token reported dead by the relay ends the Device it belonged to.

_Avoid_: device token, FCM token, APNs token — the domain never sees those.

### Push Switch

A user's one global on/off for push notifications. Off means nothing is pushed
to any of their [Devices](#device); the Devices themselves are kept, so turning
it back on takes effect at once. On by default. On the wire it is
`push_enabled`.

Distinct from a [Notification Setting](#notification-setting): the switch is one
global gate on one channel, not a preference about one kind of message.

_Avoid_: opt-out, mute.

### Notification Setting

A user's on/off for one **category** of message: the [Weekly
Summary](#weekly-summary) email (`weekly_summary_email`), which the app shows a
switch for, and the [First Workout Nudge](#first-workout-nudge)
(`first_workout_email`), which only its unsubscribe link turns off. Each
setting has a default, on, and only what the user has changed is recorded, so
a user who has changed nothing has every setting at its default. On the wire
they are the `notification_settings` object, beside `push_enabled`.

The [Push Switch](#push-switch) is not one of these and is not consulted by
mail: it gates push as a channel, whatever the category.

_Avoid_: preferences (alone), subscription, opt-in.

### Sent Record

The row a notification leaves in the `notifications` table when it goes out:
its kind, who it went to, when, and what it said. It is the fact every
scheduled rule dedupes against — a rule that runs every quarter hour finds the
same user due at each run during the hour and sends once because the record
says it already has. Which row counts is each rule's own question; the read
they share is `App\Services\Notifications\SentRecord`.

_Avoid_: log, history, audit.

### Inactivity Nudge

A push notification sent to a user who has not trained for a while, to bring
them back. "Trained" means a [Completed Session](#completed-session); a user
with none yet is measured from the day they finished onboarding.

Sent on a **ladder** — 3, 7 and 14 days of inactivity — at 18:00 in the
[Device](#device)'s local time, then never again until the user trains, which
resets the ladder. A user is not nudged while onboarding is incomplete, while a
session of theirs is in progress (active, or a [Draft
Session](#draft-session) generated within the last day), or while their [Push
Switch](#push-switch) is off.

_Avoid_: reminder — a Reminder is tied to a scheduled workout day, not to
silence; re-engagement, win-back.

### Unfinished Account

A user who registered but has not yet reached the app proper: their email is
still unverified, or it is verified and onboarding is not complete. Measured
from registration. Social sign-ins arrive verified, so for them only the second
state exists.

An Unfinished Account is nudged by **email** — it has no [Device](#device) to
push to, because permission is only asked after onboarding — on a ladder of
1, 3 and 7 days, at 10:00 local, then never again. Finishing onboarding ends
it; so does deleting the account.

_Avoid_: abandoned signup, drop-off, incomplete user.

### First Workout Nudge

An **email** to a user who finished onboarding, can use the app and has not
trained yet, naming the first workout that is waiting for them. "Trained" means
a [Completed Session](#completed-session), and one in progress counts too.

Sent on a ladder of 1, 4 and 6 days after onboarding, at 10:00 local, then
never again. Each step belongs to its own day: a missed one is skipped. On the
day before a [Signup Trial](#signup-trial) ends, it says that. A user may
unsubscribe from it (`first_workout_email`). It never mentions a price or
subscribing.

_Avoid_: activation email, onboarding email (onboarding is over by then).

### Weekly Summary

An **email**, sent Monday at 08:00 local, telling a user how their last full
training week went against the one before: workouts, volume, time and the
direction of travel. The numbers are the [Weekly Progress](#weekly-progress)
numbers, in the user's [Unit System](#unit-system).

Sent only to users who trained in one of the two weeks it compares; a user who
trained in neither hears from the [Inactivity Nudge](#inactivity-nudge)
instead. It is not about the user's account, so a user may unsubscribe from it.

_Avoid_: weekly report, digest, recap.

## Exercises

### Archived Exercise

An exercise retired from the catalogue: no longer offered when searching,
picking or generating, but still shown everywhere it was already used — in
plans, sessions and history. An exercise that anyone ever used is archived,
never deleted; only one nobody used can be deleted outright.

_Avoid_: deleted exercise, disabled exercise, hidden exercise.

### Partner Override

A partner's own description, image or video for a catalogue exercise, shown to
that partner's members instead of the catalogue's. Anything the override leaves
blank falls back to the catalogue.

_Avoid_: partner exercise (that is the link, not the content), custom exercise.

## Partners

### House Partner

The partner that is Fit Nation itself, our own brand. Everyone who joins
without a gym belongs to it, so every user has a partner — only admin
accounts have none, and they are not users in this sense. Its members are the
ones who pay for the app.

_Avoid_: direct user, no-partner user, default partner.

### Sponsoring Partner

An active partner on the sponsor plan: it pays for its members, so they have
access without a subscription of their own. A deactivated partner sponsors no
one, whatever its plan. Expected to stay rare — the
[House Partner](#house-partner) is the paying base.

_Avoid_: B2B partner, paid partner.

### Acquisition Partner

The partner a user belonged to when their subscription row was first
created, stored on the subscription (`subscriptions.partner_id`) and frozen
there: it says which gym brought in that paying user, even after the user
moves to another partner. Only `SubscriptionRecord` writes it.

_Avoid_: subscription partner, current partner (that is `users.partner_id`).

## Access

### Access Source

Why a user may use the app, read off the rules alone: **Subscribed**,
**Trial** (a store trial), **Signup Trial**, **Cancelled, paid until** (they cancelled but the period they paid
for has not run out), **Billing issue**, **Paused**, **Sponsored** (their partner is a
[Sponsoring Partner](#sponsoring-partner)), **Complimentary**
([Complimentary Access](#complimentary-access)), or **None**. It is the same
whether or not subscriptions are enforced: while they are not, a user with
None still gets in, and None is exactly who the paywall would stop.

_Avoid_: entitlement (that is what access grants, not where it comes from),
plan.

### Complimentary Access

Access an admin grants a user by hand, until a date, without payment — to
help someone stuck or to let a person in early.

_Avoid_: grace period — a cancelled subscription still running to its end is
not this, and is not called grace either.

### Signup Trial

Free access a new user gets for a fixed number of days from the moment they
finish onboarding, with no payment and no store involved. Once per account. We
set its length, not the stores. Every new user gets one, except the store half
of the [Trial Test](#trial-test). Distinct from
[Complimentary Access](#complimentary-access) (granted by an admin) and from a
store **Trial** (part of a subscription).

_Avoid_: free trial (alone — ambiguous with the store trial), grace period.

### Trial Test

A comparison of two ways to start, for new customers of the
[House Partner](#house-partner). One half gets the
[Signup Trial](#signup-trial) and meets the paywall when it ends. The other
half meets the paywall right after onboarding, with plans that begin with a
store **Trial**. Which half is drawn when the account is created and never
changes. The winner is the half with more paying users per 100 sign-ups.

_Avoid_: experiment, cohort, variant A and B (say which half).

### Free Access

Access until a date with no payment: a [Signup Trial](#signup-trial) or
[Complimentary Access](#complimentary-access). The user carries one date and
the kind beside it (`free_access_kind` on the wire); a new grant replaces the
old one, so an admin grant over a running Signup Trial makes it Complimentary.
The kind outlives the date, which is how the Signup Trial stays once per
account.

_Avoid_: grace period (the column is still `grace_period_ends_at`; the name is
kept, not the meaning).

### Subscription Sync

The backend re-reading a user's subscription from RevenueCat on the app's
request, instead of waiting for a webhook. It records what RevenueCat says now,
so a webhook about anything older cannot undo it. It is how a user who paid,
but whose webhook is late or lost, gets their access recorded.

_Avoid_: restore (that is the store's re-delivery of past purchases to a device), refresh.

### Billing Retry

A subscription whose renewal charge failed while the store retries it
(`billing_issue`). It keeps access until the store's own grace-period end, or
the paid period's end when the store gives none. "Grace period" here is
always the store's, never [Free Access](#free-access).

### Subscription Extension

The store moving a subscription's end later without a charge (an Apple
extension, a Play deferral), or RevenueCat letting access through a store
outage (a temporary entitlement, a day at most). It only ever moves the end
later, reopens an expired subscription, and leaves any other status as it was.

### Expected Monthly Revenue

What the paying subscriptions are expected to bring in per month, in **USD**:
each monthly subscription's price, plus each yearly subscription's price ÷ 12.
"Paying" means a subscription that still grants access and is not in a trial,
so a cancelled one still running to its paid-until date counts and a trial
counts nothing. Production subscriptions only. The price is RevenueCat's USD
figure for the last transaction, not the amount in the currency the user paid.

_Avoid_: MRR (it implies accounting rules this does not follow), revenue (alone).

## Nutrition

### Nutrition

Deficit, Fit Nation's nutrition tracker, opened inside the app from the Profile
tab, where a member plans and logs their meals in the same subscription. Deficit
is a separate app with its own server and accounts: a tap asks this server for a
one-time login link, and Deficit makes the member's account on their first tap
from the name, email and profile we send, copied once. Who can open it: a user
whose partner offers it, a switch an admin turns on per partner (the
[House Partner](#house-partner)'s covers everyone who joined without a gym, and
admin accounts; a deactivated partner offers nothing), and whose
[Access Source](#access-source)
is not None. Deleting an account here deletes the one Nutrition made too.

_Avoid_: meal planner (the old one is gone), Deficit (alone: that is the app
behind it, which also has its own website).

## Admin

### Activity Status

The one label that says where a user stands with training, read off their
[Completed Sessions](#completed-session):

- **Unfinished** — an [Unfinished Account](#unfinished-account).
- **New** — onboarded, no Completed Session yet, onboarded under 14 days ago.
- **Active** — a Completed Session in the last 7 days.
- **Slipping** — last Completed Session 7–14 days ago.
- **Inactive** — none in over 14 days, or New for over 14 days.
- **Deleted** — the account is deleted.

The day boundaries are the [Inactivity Nudge](#inactivity-nudge) ladder's, so a
Slipping user is one the nudges are working on.

_Avoid_: engagement level, churned, dormant.

### Admin Change

A record of something a super admin changed about a user by hand: a grant,
extension or early end of [Complimentary Access](#complimentary-access), an
early end of a [Signup Trial](#signup-trial), a move to another partner, or
a cancelled [Stuck Session](#stuck-session). It says who, when, what (until,
from → to, or which session) and why. The user page lists them as "Admin
changes". Only what an admin changed by hand; it is not a general audit log.

_Avoid_: audit log, activity log.

<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

/**
 * Turns one kind of email off for the user named in a signed link and says so.
 * Which kind is the Notification Setting its route names (routes/web.php). No
 * login: the signature is the proof, and it is checked by the `signed`
 * middleware before this runs. GET and POST do the same thing, so a mail
 * client's List-Unsubscribe-Post and a person's click land in one place.
 */
class EmailUnsubscribeController extends Controller
{
    public function __invoke(User $user, string $setting): View
    {
        $user->setNotificationSetting($setting, false);
        $user->save();

        return view('emails.unsubscribed', [
            'user' => $user->loadMissing('partner.identity'),
            'confirmation' => __("notifications.unsubscribed.{$setting}"),
            'appUrl' => route('app.get'),
        ]);
    }
}

<?php

declare(strict_types=1);

return [
    'reset_two_factor' => [
        'name' => 'Reset two-factor authentication',
        'confirm' => 'This resets the two-factor authentication of the selected users. Their authenticator, recovery codes and trusted devices are removed, they are logged out on every device (sessions and access tokens) and they get an email about the reset. They set up two-factor authentication again when they next log in. Resetting your own logs you out as well.',
        'button' => 'Reset two-factor authentication',
        'password' => 'Your password',
        'password_help' => 'Enter your own password to confirm this action.',
        'done' => 'The two-factor authentication was reset.',
    ],
    'suspend_account' => [
        'name' => 'Suspend account',
        'confirm' => 'This suspends the selected accounts. They are logged out on every device (sessions, access tokens and trusted devices) and can\'t log in until the suspension ends or is lifted. They see until when, never the reason.',
        'button' => 'Suspend',
        'ends_at' => 'Until',
        'ends_at_help' => 'Leave empty to suspend until the suspension is lifted.',
        'reason' => 'Reason',
        'reason_help' => 'For admins only; the user never sees it.',
        'done' => 'The accounts were suspended.',
    ],
    'lift_suspension' => [
        'name' => 'Lift suspension',
        'confirm' => 'The selected accounts can log in again.',
        'button' => 'Lift suspension',
        'done' => 'The suspension was lifted.',
    ],
    'log_out_everywhere' => [
        'name' => 'Log out everywhere',
        'confirm' => 'This logs the selected users out on every device: their sessions, access tokens and trusted devices end. They can log in again.',
        'button' => 'Log out everywhere',
        'done' => 'The users were logged out everywhere.',
    ],
];

<?php

declare(strict_types=1);

return [
    'magic_link' => [
        'subject' => 'Your magic link',
        'introduction' => 'Use the button below or type this code to log in.',
        'same_device' => 'The button and the code only work on the device where you asked for this mail.',
    ],
    'confirmation_code' => [
        'subject' => 'Your confirmation code',
        'introduction' => 'Use this code to confirm it is you.',
    ],
    'code' => [
        'code' => 'Your code: :code',
        'action' => 'Log in',
        'expiry' => 'The code expires in :minutes minutes and works once.',
        'ignore' => 'Did you not request this code? Then you can ignore this email.',
    ],
    'lockout' => [
        'subject' => 'Your account is locked for a while',
        'locked' => [
            'email_code' => 'A code from our emails was typed in wrong too many times, so codes don\'t work for your account until :date. The link in a new email still works.',
            'two_factor' => 'The code for two-factor authentication was entered wrong too many times, so it can\'t be entered for your account until :date.',
            'password' => 'A wrong password was entered too many times, so your password doesn\'t work for your account until :date on devices you haven\'t logged in on before. Devices you logged in on before still work.',
        ],
        'unexpected' => 'Was this not you? Then someone may know your email address. You don\'t need to do anything, but contact us if it keeps happening.',
    ],
    'new_device' => [
        'subject' => 'New login to your account',
        'logged_in' => 'Your account was logged in on a device you hadn\'t used before: :device, on :date.',
        'unexpected' => 'Was this you? Then you don\'t need to do anything. If it wasn\'t, change your password right away and log out of your other sessions.',
    ],
    'email_verification' => [
        'subject' => 'Verify your email address',
        'introduction' => 'Confirm that this is your email address to finish setting up your account.',
        'action' => 'Verify email address',
        'expiry' => 'The link expires in :minutes minutes and works once.',
        'ignore' => 'Did you not create an account? Then you can ignore this email.',
    ],
    'account_exists' => [
        'subject' => 'You already have an account',
        'introduction' => 'Someone tried to sign up with this email address, but it already has an account.',
        'next' => 'Log in instead. Forgot your password? Then reset it on the login page.',
        'ignore' => 'Was this not you? Then you can ignore this email.',
    ],
    'email_change_confirm' => [
        'subject' => 'Confirm your new email address',
        'introduction' => 'Confirm that this is your new email address for your account.',
        'action' => 'Confirm email address',
        'expiry' => 'The link expires in :minutes minutes and works once.',
        'ignore' => 'Did you not ask for this? Then you can ignore this email; nothing changes.',
    ],
    'email_change_requested' => [
        'subject' => 'Your email address is being changed',
        'requested' => 'You asked to change the email address of your account to :email.',
        'requested_by_admin' => 'An administrator asked to change the email address of your account to :email.',
        'unexpected' => 'Was this not you? Then use the button below before :date. It stops the change or changes the address back, logs you out everywhere and lets you set a new password.',
        'action' => 'This wasn\'t me',
    ],
    'two_factor_reset' => [
        'subject' => 'Your two-factor authentication was reset',
        'reset_by' => ':name reset the two-factor authentication of your account on :date.',
        'reset' => 'The two-factor authentication of your account was reset on :date.',
        'next' => 'Log in again and set up two-factor authentication again.',
        'unexpected' => 'Did you not expect this? Then contact us right away.',
    ],
];

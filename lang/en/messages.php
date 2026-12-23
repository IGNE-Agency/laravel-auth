<?php

declare(strict_types=1);

return [
    'password_unavailable' => 'Your account does not use a password.',
    'magic_link_sent' => 'If the account can log in with a code, we have emailed one.',
    'confirmation_code_sent' => 'We have emailed you a confirmation code.',
    'magic_link_unavailable' => 'Your account does not confirm with an emailed code.',
    'magic_link_mail' => [
        'subject' => 'Your magic link',
        'introduction' => 'Use the button below or type this code to log in.',
    ],
    'confirmation_code_mail' => [
        'subject' => 'Your confirmation code',
        'introduction' => 'Use this code to confirm it is you.',
    ],
    'code_mail' => [
        'code' => 'Your code: :code',
        'action' => 'Log in',
        'expiry' => 'The code expires in :minutes minutes and works once.',
        'ignore' => 'Did you not request this code? Then you can ignore this email.',
    ],
    'lockout_mail' => [
        'subject' => 'Your account is locked for a while',
        'locked' => [
            'email_code' => 'A code from our emails was typed in wrong too many times, so codes don\'t work for your account until :date. The link in a new email still works.',
            'two_factor' => 'The code for two-factor authentication was entered wrong too many times, so it can\'t be entered for your account until :date.',
        ],
        'unexpected' => 'Was this not you? Then someone may know your email address. You don\'t need to do anything, but contact us if it keeps happening.',
    ],
    'registration_requested' => 'If the address can be used, we have emailed it. Check your inbox to continue.',
    'email_verification_sent' => 'If the account still needs to verify its email address, we have emailed a new link.',
    'verification_link_invalid' => 'This link was used, has expired or was replaced by a newer one. Request a new link.',
    'email_unverified' => 'Verify your email address first. We have emailed you a new link.',
    'email_verification_mail' => [
        'subject' => 'Verify your email address',
        'introduction' => 'Confirm that this is your email address to finish setting up your account.',
        'action' => 'Verify email address',
        'expiry' => 'The link expires in :minutes minutes and works once.',
        'ignore' => 'Did you not create an account? Then you can ignore this email.',
    ],
    'account_exists_mail' => [
        'subject' => 'You already have an account',
        'introduction' => 'Someone tried to sign up with this email address, but it already has an account.',
        'next' => 'Log in instead. Forgot your password? Then reset it on the login page.',
        'ignore' => 'Was this not you? Then you can ignore this email.',
    ],
    'email_change_requested' => 'We have emailed a link to the new address. The change takes effect once it is confirmed there.',
    'email_unchanged' => 'This is already your email address.',
    'email_changed' => 'Your email address was changed.',
    'email_change_cancelled' => 'The change of your email address was cancelled. You were logged out everywhere. If you log in with a password, we emailed you a link to set a new one.',
    'email_change_reverted' => 'Your email address was changed back. You were logged out everywhere. If you log in with a password, we emailed you a link to set a new one.',
    'email_change_link_invalid' => 'This link was used, has expired or was replaced by a newer one.',
    'email_taken' => 'This email address can\'t be used.',
    'email_change_confirm_mail' => [
        'subject' => 'Confirm your new email address',
        'introduction' => 'Confirm that this is your new email address for your account.',
        'action' => 'Confirm email address',
        'expiry' => 'The link expires in :minutes minutes and works once.',
        'ignore' => 'Did you not ask for this? Then you can ignore this email; nothing changes.',
    ],
    'email_change_requested_mail' => [
        'subject' => 'Your email address is being changed',
        'requested' => 'You asked to change the email address of your account to :email.',
        'requested_by_admin' => 'An administrator asked to change the email address of your account to :email.',
        'unexpected' => 'Was this not you? Then use the button below before :date. It stops the change or changes the address back, logs you out everywhere and lets you set a new password.',
        'action' => 'This wasn\'t me',
    ],
    'two_factor_setup_required' => 'Set up two-factor authentication to continue.',
    'two_factor_required' => 'Confirm it is you with the code from your authenticator app to continue.',
    'current_session' => 'Log out to end the session you are using.',
    'identity_confirmation_required' => 'Confirm your identity to continue.',
    'two_factor_reset_mail' => [
        'subject' => 'Your two-factor authentication was reset',
        'reset_by' => ':name reset the two-factor authentication of your account on :date.',
        'reset' => 'The two-factor authentication of your account was reset on :date.',
        'next' => 'Log in again and set up two-factor authentication again.',
        'unexpected' => 'Did you not expect this? Then contact us right away.',
    ],
    'reset_two_factor_action' => [
        'name' => 'Reset two-factor authentication',
        'confirm' => 'This resets the two-factor authentication of the selected users. Their authenticator, recovery codes and trusted devices are removed, they are logged out on every device (sessions and access tokens) and they get an email about the reset. They set up two-factor authentication again when they next log in. Resetting your own logs you out as well.',
        'button' => 'Reset two-factor authentication',
        'password' => 'Your password',
        'password_help' => 'Enter your own password to confirm this action.',
        'done' => 'The two-factor authentication was reset.',
    ],
];

<?php

declare(strict_types=1);

return [
    'magic_link' => [
        'subject' => 'Je inlogcode',
        'introduction' => 'Gebruik de knop hieronder of vul deze code in om in te loggen.',
        'same_device' => 'De knop en de code werken alleen op het apparaat waarop je deze e-mail hebt aangevraagd.',
    ],
    'confirmation_code' => [
        'subject' => 'Je bevestigingscode',
        'introduction' => 'Gebruik deze code om te bevestigen dat jij het bent.',
    ],
    'code' => [
        'code' => 'Je code: :code',
        'action' => 'Inloggen',
        'expiry' => 'De code verloopt over :minutes minuten en werkt één keer.',
        'ignore' => 'Heb je niet om deze code gevraagd? Dan kun je deze e-mail negeren.',
    ],
    'lockout' => [
        'subject' => 'Je account is een tijdje vergrendeld',
        'locked' => [
            'email_code' => 'Een code uit onze e-mails is te vaak verkeerd ingevuld, daarom werken codes voor je account niet tot :date. De link in een nieuwe e-mail werkt wel.',
            'two_factor' => 'De code voor tweestapsverificatie is te vaak verkeerd ingevuld, daarom kan hij voor je account pas weer na :date worden ingevuld.',
            'password' => 'Er is te vaak een verkeerd wachtwoord ingevuld, daarom werkt je wachtwoord tot :date niet op apparaten waarop je nog niet hebt ingelogd. Op apparaten waarop je al eerder inlogde, werkt het wel.',
        ],
        'unexpected' => 'Was jij dit niet? Dan kent iemand misschien je e-mailadres. Je hoeft niets te doen, maar neem contact met ons op als het blijft gebeuren.',
    ],
    'new_device' => [
        'subject' => 'Nieuwe inlog op je account',
        'logged_in' => 'Er is op je account ingelogd op een apparaat dat je nog niet eerder gebruikte: :device, op :date.',
        'unexpected' => 'Was jij dit? Dan hoef je niets te doen. Zo niet, wijzig dan meteen je wachtwoord en log uit op je andere sessies.',
    ],
    'email_verification' => [
        'subject' => 'Bevestig je e-mailadres',
        'introduction' => 'Bevestig dat dit jouw e-mailadres is om je account af te maken.',
        'action' => 'E-mailadres bevestigen',
        'expiry' => 'De link verloopt over :minutes minuten en werkt één keer.',
        'ignore' => 'Heb je geen account aangemaakt? Dan kun je deze e-mail negeren.',
    ],
    'account_exists' => [
        'subject' => 'Je hebt al een account',
        'introduction' => 'Iemand probeerde zich aan te melden met dit e-mailadres, maar er is al een account mee.',
        'next' => 'Log in plaats daarvan in. Wachtwoord vergeten? Stel het dan opnieuw in via de inlogpagina.',
        'ignore' => 'Was jij dit niet? Dan kun je deze e-mail negeren.',
    ],
    'email_change_confirm' => [
        'subject' => 'Bevestig je nieuwe e-mailadres',
        'introduction' => 'Bevestig dat dit het nieuwe e-mailadres van je account is.',
        'action' => 'E-mailadres bevestigen',
        'expiry' => 'De link verloopt over :minutes minuten en werkt één keer.',
        'ignore' => 'Heb je hier niet om gevraagd? Dan kun je deze e-mail negeren; er verandert niets.',
    ],
    'email_change_requested' => [
        'subject' => 'Je e-mailadres wordt gewijzigd',
        'requested' => 'Je hebt gevraagd om het e-mailadres van je account te wijzigen in :email.',
        'requested_by_admin' => 'Een beheerder heeft gevraagd om het e-mailadres van je account te wijzigen in :email.',
        'unexpected' => 'Was jij dit niet? Gebruik dan vóór :date de knop hieronder. Die stopt de wijziging of zet het adres terug, logt je overal uit en laat je een nieuw wachtwoord instellen.',
        'action' => 'Dit was ik niet',
    ],
    'two_factor_reset' => [
        'subject' => 'Je tweestapsverificatie is gereset',
        'reset_by' => ':name heeft op :date de tweestapsverificatie van je account gereset.',
        'reset' => 'De tweestapsverificatie van je account is op :date gereset.',
        'next' => 'Log opnieuw in en stel je tweestapsverificatie opnieuw in.',
        'unexpected' => 'Had je dit niet verwacht? Neem dan direct contact met ons op.',
    ],
];

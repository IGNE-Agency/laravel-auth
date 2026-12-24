<?php

declare(strict_types=1);

return [
    'reset_two_factor' => [
        'name' => 'Tweestapsverificatie resetten',
        'confirm' => 'Hiermee reset je de tweestapsverificatie van de geselecteerde gebruikers. Hun authenticator, herstelcodes en vertrouwde apparaten worden verwijderd, ze worden op elk apparaat uitgelogd (sessies en toegangstokens) en ze krijgen een e-mail over de reset. Bij hun volgende login stellen ze tweestapsverificatie opnieuw in. Reset je je eigen tweestapsverificatie, dan word je zelf ook uitgelogd.',
        'button' => 'Tweestapsverificatie resetten',
        'password' => 'Je wachtwoord',
        'password_help' => 'Vul je eigen wachtwoord in om deze actie te bevestigen.',
        'done' => 'De tweestapsverificatie is gereset.',
    ],
    'suspend_account' => [
        'name' => 'Account blokkeren',
        'confirm' => 'Hiermee blokkeer je de geselecteerde accounts. Ze worden op elk apparaat uitgelogd (sessies, toegangstokens en vertrouwde apparaten) en kunnen niet inloggen tot de blokkade afloopt of wordt opgeheven. Ze zien tot wanneer, nooit de reden.',
        'button' => 'Blokkeren',
        'ends_at' => 'Tot',
        'ends_at_help' => 'Laat leeg om te blokkeren tot de blokkade wordt opgeheven.',
        'reason' => 'Reden',
        'reason_help' => 'Alleen voor beheerders; de gebruiker ziet dit nooit.',
        'done' => 'De accounts zijn geblokkeerd.',
    ],
    'lift_suspension' => [
        'name' => 'Blokkade opheffen',
        'confirm' => 'De geselecteerde accounts kunnen weer inloggen.',
        'button' => 'Blokkade opheffen',
        'done' => 'De blokkade is opgeheven.',
    ],
    'log_out_everywhere' => [
        'name' => 'Overal uitloggen',
        'confirm' => 'Hiermee log je de geselecteerde gebruikers op elk apparaat uit: hun sessies, toegangstokens en vertrouwde apparaten vervallen. Ze kunnen opnieuw inloggen.',
        'button' => 'Overal uitloggen',
        'done' => 'De gebruikers zijn overal uitgelogd.',
    ],
];

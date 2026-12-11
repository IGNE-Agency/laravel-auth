<?php

declare(strict_types=1);

return [
    'password_unavailable' => 'Je account gebruikt geen wachtwoord.',
    'magic_link_sent' => 'Als het account met een code kan inloggen, hebben we er een gemaild.',
    'confirmation_code_sent' => 'We hebben je een bevestigingscode gemaild.',
    'magic_link_unavailable' => 'Je account bevestigt niet met een gemailde code.',
    'magic_link_mail' => [
        'subject' => 'Je inlogcode',
        'introduction' => 'Gebruik de knop hieronder of vul deze code in om in te loggen.',
    ],
    'confirmation_code_mail' => [
        'subject' => 'Je bevestigingscode',
        'introduction' => 'Gebruik deze code om te bevestigen dat jij het bent.',
    ],
    'code_mail' => [
        'code' => 'Je code: :code',
        'action' => 'Inloggen',
        'expiry' => 'De code verloopt over :minutes minuten en werkt één keer.',
        'ignore' => 'Heb je niet om deze code gevraagd? Dan kun je deze e-mail negeren.',
    ],
    'lockout_mail' => [
        'subject' => 'Je account is een tijdje vergrendeld',
        'locked' => [
            'email_code' => 'Een code uit onze e-mails is te vaak verkeerd ingevuld, daarom werken codes voor je account niet tot :date. De link in een nieuwe e-mail werkt wel.',
            'two_factor' => 'De code voor tweestapsverificatie is te vaak verkeerd ingevuld, daarom kan hij voor je account pas weer na :date worden ingevuld.',
        ],
        'unexpected' => 'Was jij dit niet? Dan kent iemand misschien je e-mailadres. Je hoeft niets te doen, maar neem contact met ons op als het blijft gebeuren.',
    ],
    'registration_requested' => 'Als het adres gebruikt kan worden, hebben we het een e-mail gestuurd. Kijk in je inbox om verder te gaan.',
    'email_verification_sent' => 'Als het account zijn e-mailadres nog moet bevestigen, hebben we een nieuwe link gestuurd.',
    'verification_link_invalid' => 'Deze link is al gebruikt, verlopen of vervangen door een nieuwere. Vraag een nieuwe link aan.',
    'email_unverified' => 'Bevestig eerst je e-mailadres. We hebben je een nieuwe link gestuurd.',
    'email_verification_mail' => [
        'subject' => 'Bevestig je e-mailadres',
        'introduction' => 'Bevestig dat dit jouw e-mailadres is om je account af te maken.',
        'action' => 'E-mailadres bevestigen',
        'expiry' => 'De link verloopt over :minutes minuten en werkt één keer.',
        'ignore' => 'Heb je geen account aangemaakt? Dan kun je deze e-mail negeren.',
    ],
    'account_exists_mail' => [
        'subject' => 'Je hebt al een account',
        'introduction' => 'Iemand probeerde zich aan te melden met dit e-mailadres, maar er is al een account mee.',
        'next' => 'Log in plaats daarvan in. Wachtwoord vergeten? Stel het dan opnieuw in via de inlogpagina.',
        'ignore' => 'Was jij dit niet? Dan kun je deze e-mail negeren.',
    ],
    'two_factor_setup_required' => 'Stel tweestapsverificatie in om verder te gaan.',
    'two_factor_required' => 'Bevestig met de code uit je authenticator-app dat jij het bent om verder te gaan.',
    'current_session' => 'Log uit om de sessie te beëindigen die je nu gebruikt.',
    'identity_confirmation_required' => 'Bevestig je identiteit om verder te gaan.',
    'two_factor_reset_mail' => [
        'subject' => 'Je tweestapsverificatie is gereset',
        'reset_by' => ':name heeft op :date de tweestapsverificatie van je account gereset.',
        'reset' => 'De tweestapsverificatie van je account is op :date gereset.',
        'next' => 'Log opnieuw in en stel je tweestapsverificatie opnieuw in.',
        'unexpected' => 'Had je dit niet verwacht? Neem dan direct contact met ons op.',
    ],
    'reset_two_factor_action' => [
        'name' => 'Tweestapsverificatie resetten',
        'confirm' => 'Hiermee reset je de tweestapsverificatie van de geselecteerde gebruikers. Hun authenticator, herstelcodes en vertrouwde apparaten worden verwijderd, ze worden op elk apparaat uitgelogd (sessies en toegangstokens) en ze krijgen een e-mail over de reset. Bij hun volgende login stellen ze tweestapsverificatie opnieuw in. Reset je je eigen tweestapsverificatie, dan word je zelf ook uitgelogd.',
        'button' => 'Tweestapsverificatie resetten',
        'password' => 'Je wachtwoord',
        'password_help' => 'Vul je eigen wachtwoord in om deze actie te bevestigen.',
        'done' => 'De tweestapsverificatie is gereset.',
    ],
];

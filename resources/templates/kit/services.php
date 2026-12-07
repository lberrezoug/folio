<?php

/**
 * Services suggested in the Catalogue for the declared activities ("Generate from my
 * activities"). Scope: an ANAE domain, group or activity code. No price: the owner sets it,
 * and the service stays inactive until then. One name per kit language.
 */
return [
    // 010000 Consulting, expertise and training
    ['scope' => '010000', 'unit' => 'day', 'name' => ['fr' => 'Journée de conseil', 'en' => 'Consulting day']],
    ['scope' => '010000', 'unit' => 'day', 'name' => ['fr' => 'Journée de formation', 'en' => 'Training day']],
    ['scope' => '010000', 'unit' => 'flat', 'name' => ['fr' => 'Diagnostic et recommandations', 'en' => 'Assessment and recommendations']],

    // 020000 Digital services
    ['scope' => '020000', 'unit' => 'day', 'name' => ['fr' => 'Journée de développement', 'en' => 'Development day']],
    ['scope' => '020000', 'unit' => 'month', 'name' => ['fr' => 'Maintenance mensuelle', 'en' => 'Monthly maintenance']],
    ['scope' => '020000', 'unit' => 'hour', 'name' => ['fr' => 'Intervention ou assistance', 'en' => 'Support or intervention']],

    // 030000 Personal services
    ['scope' => '030000', 'unit' => 'hour', 'name' => ['fr' => 'Heure d\'intervention à domicile', 'en' => 'Hour of home service']],
    ['scope' => '030000', 'unit' => 'month', 'name' => ['fr' => 'Forfait mensuel d\'accompagnement', 'en' => 'Monthly support package']],
    ['scope' => '030000', 'unit' => 'session', 'name' => ['fr' => 'Séance', 'en' => 'Session']],

    // 040000 Home services
    ['scope' => '040000', 'unit' => 'flat', 'name' => ['fr' => 'Déplacement', 'en' => 'Call-out fee']],
    ['scope' => '040000', 'unit' => 'hour', 'name' => ['fr' => 'Main-d\'œuvre', 'en' => 'Labour']],
    ['scope' => '040000', 'unit' => 'unit', 'name' => ['fr' => 'Pièce fournie', 'en' => 'Part supplied']],

    // 050000 Leisure and events
    ['scope' => '050000', 'unit' => 'flat', 'name' => ['fr' => 'Organisation d\'événement', 'en' => 'Event organisation']],
    ['scope' => '050000', 'unit' => 'day', 'name' => ['fr' => 'Coordination sur place', 'en' => 'On-site coordination']],
    ['scope' => '050000', 'unit' => 'session', 'name' => ['fr' => 'Animation', 'en' => 'Hosting session']],

    // 060000 Business services
    ['scope' => '060000', 'unit' => 'hour', 'name' => ['fr' => 'Intervention technique', 'en' => 'Technical intervention']],
    ['scope' => '060000', 'unit' => 'flat', 'name' => ['fr' => 'Contrôle ou inspection', 'en' => 'Inspection']],
    ['scope' => '060000', 'unit' => 'month', 'name' => ['fr' => 'Maintenance préventive mensuelle', 'en' => 'Monthly preventive maintenance']],

    // 070000 Culture, communication and audiovisual
    ['scope' => '070000', 'unit' => 'day', 'name' => ['fr' => 'Journée de prestation', 'en' => 'Day of service']],
    ['scope' => '070000', 'unit' => 'hour', 'name' => ['fr' => 'Montage et post-production', 'en' => 'Editing and post-production']],
    ['scope' => '070000', 'unit' => 'flat', 'name' => ['fr' => 'Cession de droits d\'exploitation', 'en' => 'Assignment of usage rights']],
];

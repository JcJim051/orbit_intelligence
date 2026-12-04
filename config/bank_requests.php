<?php

return [
    'procedure_types' => [
        'project_registration' => 'Registro, actualización y ajuste de proyectos en el Banco de Programas y Proyectos',
        'bank_certificate' => 'Solicitud de certificado del Banco de Programas y Proyectos',
        'technical_opinion' => 'Conceptos técnicos',
        'budget_certificate' => 'Certificados para trámites presupuestales',
        'cancellation' => 'Anulaciones',
        'release' => 'Liberaciones',
        'addition' => 'Adiciones',
    ],
    'bpin_procedure_types' => [
        'project_registration',
        'technical_opinion',
        'budget_certificate',
        'cancellation',
        'release',
        'addition',
    ],
    'certificate_options' => [
        'cps_new' => 'CPS Nuevo',
        'cps_add' => 'CPS Adición',
        'process' => 'Proceso',
        'cps_add_m' => 'CPS Adición en masivo',
        'cps_new_m' => 'CPS Nuevo en masivo',
    ],
    'mass_certificate_options' => ['cps_add_m', 'cps_new_m'],
    'cop_pattern' => '(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)(?:,[0-9]{1,2})?',
];

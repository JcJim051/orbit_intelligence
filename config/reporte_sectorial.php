<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Disco privado para pasivas, evidencias y soportes
    |--------------------------------------------------------------------------
    | El disco "local" de Laravel apunta a storage/app/private y no se publica.
    */
    'disk' => env('REPORTE_SECTORIAL_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Base del techo
    |--------------------------------------------------------------------------
    | Columna de la pasiva que se suma para calcular el techo por proyecto, fuente y dependencia.
    | Valores admitidos: apropiacion_definitiva (por defecto), apropiacion_inicial, cdp, compromisos.
    */
    'base_techo' => env('REPORTE_SECTORIAL_BASE_TECHO', 'apropiacion_definitiva'),

    /*
    |--------------------------------------------------------------------------
    | Columnas esperadas de la pasiva (InfMesPptoCDP del PCT)
    |--------------------------------------------------------------------------
    | Cada campo interno acepta uno o varios encabezados (sin tildes ni mayúsculas importan).
    | La fila de encabezados se detecta buscando el encabezado de "identificacion".
    | Formatos admitidos: .xlsx, .csv (separador , ; o tabulador). El .xls del PCT se guarda antes como .xlsx.
    */
    'pasiva' => [
        'entidades' => [
            'general' => [
                'label' => 'Gobernación del Meta · Pasiva general',
                'dependencia_codigo' => null,
            ],
            'aim' => [
                'label' => 'Agencia para la Infraestructura del Meta · AIM',
                'dependencia_codigo' => 'AIM',
            ],
            'casa-cultura' => [
                'label' => 'Casa de la Cultura Jorge Eliécer Gaitán',
                'dependencia_codigo' => 'CASA CULTURA',
                'permitir_sin_fuente' => true,
            ],
            'idermeta' => [
                'label' => 'Instituto de Deporte y Recreación del Meta · IDERMETA',
                'dependencia_codigo' => 'IDERMETA',
            ],
            'instituto-cultura' => [
                'label' => 'Instituto de Cultura del Meta',
                'dependencia_codigo' => 'INST. CULTURA',
            ],
            'transito-transporte' => [
                'label' => 'Instituto Departamental de Tránsito y Transporte del Meta',
                'dependencia_codigo' => 'TRANSITO',
            ],
            'turismo' => [
                'label' => 'Instituto de Turismo del Meta',
                'dependencia_codigo' => 'INST. TURISMO',
            ],
        ],
        'columnas' => [
            'identificacion' => ['IDENTIFICACION PRESUPUESTAL', 'IDENTIFICACION', 'RUBRO PRESUPUESTAL', 'RUBRO', 'COD CTA', 'CODIGO'],
            'fuente_separada' => ['REC', 'RECURSO', 'FUENTE', 'FUENTE INT'],
            'concepto' => ['CONCEPTO', 'DESCRIPCION', 'NOMRE', 'NOMBRE', 'DENOMINACION DEL RUBRO PRESUPUESTAL'],
            'apropiacion_inicial' => ['INICIAL', 'APROPIACION INICIAL', 'PPTO INI'],
            'modificaciones' => ['MODIFICACIONES'],
            'apropiacion_definitiva' => ['DEFINITIVA', 'DEFINITIVO', 'APROPIACION DEFINITIVA', 'APROPIACION VIGENTE'],
            'cdp' => ['CERTIFICADOS', 'CDP', 'CDP EXPEDIDOS', 'VALOR CDP NETO'],
            'compromisos' => ['COMPROMISOS', 'COMPROMISOS TOTALES', 'ACUMULADO COMPROMISOS', 'RP', 'REGISTROS'],
            'obligaciones' => ['OBLIGACIONES', 'OBLIGACIONES TOTALES', 'ACUMULADO OBLIGACIONES'],
            'pagos' => ['PAGOS', 'PAGOS TOTALES', 'PAGOS ACUMULADOS'],
        ],
        'obligatorias' => ['identificacion', 'concepto', 'apropiacion_definitiva'],
        'filas_busqueda_encabezado' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tolerancias
    |--------------------------------------------------------------------------
    */
    'tolerancia_focalizacion_porcentaje' => 0.01,
    'tolerancia_techo' => 0.0,

    /*
    |--------------------------------------------------------------------------
    | Evidencias
    |--------------------------------------------------------------------------
    */
    'evidencias' => [
        'max_kb' => 20480,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'docx', 'doc', 'zip', 'csv'],
    ],
];

<?php

return [
    // Si se omite, se busca una única conexión MySQL cuyo database sea bdcbcsirus.
    'connection' => env('COMBUSTIBLE_DB_CONNECTION'),
    'database' => 'bdcbcsirus',
    'timezone' => 'America/Merida',
    // Tope por carga; detecta capturas con el punto decimal corrido (27000 en vez de 27.000).
    'max_litros' => 300,
];

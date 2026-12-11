<?php

return [

    // Cuántos capítulos próximos (en promoción) de cada serie se enseñan a los visitantes.
    // El resto se puede subir ya, pero queda oculto hasta que le toque.
    'avance_visibles' => (int) env('SERIES_AVANCE_VISIBLES', 2),

];

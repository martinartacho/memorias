<?php

return [

    // Cuántos capítulos próximos (en promoción) de cada serie se enseñan a los visitantes.
    // El resto se puede subir ya, pero queda oculto hasta que le toque.
    'avance_visibles' => (int) env('SERIES_AVANCE_VISIBLES', 2),

    // Una narración o capítulo en promoción solo se presenta si su fecha de publicación
    // está a este número de días o menos. Más allá queda oculto hasta que se acerque.
    'promocion_dias' => (int) env('SERIES_PROMOCION_DIAS', 45),

];

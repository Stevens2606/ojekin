<?php

return [
    /*
    | Fitur bantuan simulasi untuk tes & demo (driver "pindah" ke dekat pesanan,
    | jalan otomatis). Matikan di server sungguhan: OJEKIN_SIMULATION=false
    */
    'simulation' => (bool) env('OJEKIN_SIMULATION', true),
];

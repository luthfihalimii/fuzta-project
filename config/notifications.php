<?php

return [

    /*
    | Status order yang dikirim sebagai push ke customer (PRD 7.11).
    | Selain status di sini tidak dikirim.
    */
    'order_push_statuses' => ['accepted', 'preparing', 'ready', 'shipping', 'completed', 'cancelled', 'paid', 'failed', 'expired'],

];

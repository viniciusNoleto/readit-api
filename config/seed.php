<?php

return [

    // Conta de administração obrigatória, criada na instalação (`make install`/`install-production` → `db:seed`).
    // Os demais usuários chegam pelo cadastro público e nunca são admin.
    'admin' => [
        'name' => env('SEED_ADMIN_NAME'),
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

];

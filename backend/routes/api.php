
<?php

$router->get('/api/health', [
    ApiController::class,
    'health'
]);

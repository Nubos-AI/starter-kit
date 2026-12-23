<?php

declare(strict_types=1);

return [
    'batch_size' => (int) env('RETENTION_BATCH_SIZE', 500),

    'categories' => [],
];

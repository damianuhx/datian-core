<?php
return [
    'kind' => 'route.side-effect',
    'name' => 'deleteCascade',
    'frontend' => [
        'clientAction' => 'refresh-related-resources',
        'invalidatesArgumentTables' => true,
    ],
];

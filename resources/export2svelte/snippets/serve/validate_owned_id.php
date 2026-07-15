<?php
return [
    'kind' => 'route.validation',
    'frontend' => ['idRequiredFor' => ['PUT', 'PATCH', 'DELETE'], 'serverAuthoritative' => true],
];

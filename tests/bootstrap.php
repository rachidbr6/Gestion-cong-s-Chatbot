<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('Africa/Casablanca');
\Conges\Support\Dates::setTimezone(new DateTimeZone('Africa/Casablanca'));

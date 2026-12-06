<?php
declare(strict_types=1);
foreach(['providers','smtp','brevo','core','subscriptions','templates','queue','privacy','views','admin','http'] as $readerFile)require_once __DIR__.'/readers/'.$readerFile.'.php';

<?php
$f = 'tests/Feature/Assets/BrowserTest.php'; $s = rtrim(file_get_contents($f));
if (substr($s, -1) !== '}') exit("unexpected end\n");
file_put_contents($f, substr($s, 0, -1)."\n".file_get_contents(__DIR__.'/method.php')."}\n".file_get_contents(__DIR__.'/scope.php'));

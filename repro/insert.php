<?php
$f = 'tests/Feature/Assets/BrowserTest.php'; $s = file_get_contents($f);
$at = "    private function userWithPermission()\n";
if (substr_count($s, $at) !== 1) { echo "anchor not found once\n"; exit(1); }
$s = str_replace($at, file_get_contents(__DIR__.'/method.php')."\n".$at, $s);
file_put_contents($f, rtrim($s)."\n".file_get_contents(__DIR__.'/scope.php'));

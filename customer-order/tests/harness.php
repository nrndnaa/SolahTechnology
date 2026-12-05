<?php
/**
 * Tiny test harness (no external libraries needed).
 * Each check() is one test case with IEEE 829 style fields; results are printed
 * and saved to tests/results/*.csv so they can be opened in Excel.
 */

$GLOBALS["__results"] = [];
$GLOBALS["__suite"] = "";

function suite($name) {
    $GLOBALS["__suite"] = $name;
    echo "\n=== $name ===\n";
}

function check($id, $risk, $technique, $title, $input, $expected, $actual, $pass) {
    $GLOBALS["__results"][] = [
        "id" => $id, "suite" => $GLOBALS["__suite"], "risk" => $risk, "technique" => $technique,
        "title" => $title, "input" => $input, "expected" => $expected, "actual" => $actual,
        "status" => $pass ? "Pass" : "Fail",
    ];
    printf("  [%s] %-7s %s\n", $pass ? "PASS" : "FAIL", $id, $title);
    if (!$pass) echo "          expected: $expected\n          actual:   $actual\n";
}

function finish($name) {
    $r = $GLOBALS["__results"];
    $pass = count(array_filter($r, fn($x) => $x["status"] === "Pass"));
    printf("\n%d/%d passed (%.0f%%)\n", $pass, count($r), count($r) ? 100 * $pass / count($r) : 0);
    @mkdir(__DIR__ . "/results");
    $f = fopen(__DIR__ . "/results/$name.csv", "w");
    fputcsv($f, array_keys($r[0]));
    foreach ($r as $row) fputcsv($f, $row);
    fclose($f);
    exit($pass === count($r) ? 0 : 1);
}

/** New SQLite test database built from tests/schema_sqlite.sql (copy of database/solahtech.sql). */
function fresh_test_db($path = null) {
    $path = $path ?: sys_get_temp_dir() . "/solahtech_test_" . getmypid() . ".sqlite";
    @unlink($path);
    $pdo = new PDO("sqlite:$path");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("PRAGMA foreign_keys = ON");
    $pdo->exec(file_get_contents(__DIR__ . "/schema_sqlite.sql"));
    $GLOBALS["__db_path"] = $path;
    return $pdo;
}

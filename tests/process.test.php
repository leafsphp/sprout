<?php

declare(strict_types=1);

test('sprout()->run() returns the process exit code', function () {
    $php = escapeshellarg(PHP_BINARY);

    ob_start();
    $ok = sprout()->run("$php -r \"exit(0);\"");
    $fail = sprout()->run("$php -r \"exit(2);\"");
    ob_end_clean();

    expect($ok)->toBe(0)->and($fail)->toBe(2);
});

test('process captures output', function () {
    $php = escapeshellarg(PHP_BINARY);
    $process = sprout()->process("$php -r \"echo 'hi from process';\"");
    $process->run();

    expect($process->isSuccessful())->toBeTrue()
        ->and($process->getOutput())->toContain('hi from process');
});

test('failed processes report exit code and are not successful', function () {
    $php = escapeshellarg(PHP_BINARY);
    $process = sprout()->process("$php -r \"fwrite(STDERR, 'boom'); exit(5);\"");
    $process->run();

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getExitCode())->toBe(5)
        ->and($process->getErrorOutput())->toContain('boom');
});

test('npm install gives a folder with no package.json its own', function () {
    $parent = sys_get_temp_dir() . '/sprout-npm-' . uniqid();
    $app = "$parent/app";

    mkdir($app, 0777, true);
    file_put_contents("$parent/package.json", '{"name": "parent-project"}');

    $cwd = getcwd();
    chdir($app);

    // a stand-in package manager that only exits, so nothing is downloaded
    $php = escapeshellarg(PHP_BINARY);
    $process = sprout()->npm("$php -r \"exit(0);\" --")->install('left-pad');

    chdir($cwd);

    expect($process->isSuccessful())->toBeTrue()
        ->and(json_decode(file_get_contents("$app/package.json"), true))->toBe(['private' => true])
        ->and(file_get_contents("$parent/package.json"))->toBe('{"name": "parent-project"}');

    unlink("$app/package.json");
    unlink("$parent/package.json");
    rmdir($app);
    rmdir($parent);
});

test('npm install leaves an existing package.json alone', function () {
    $app = sys_get_temp_dir() . '/sprout-npm-' . uniqid();

    mkdir($app, 0777, true);
    file_put_contents("$app/package.json", '{"name": "mine"}');

    $cwd = getcwd();
    chdir($app);

    $php = escapeshellarg(PHP_BINARY);
    sprout()->npm("$php -r \"exit(0);\" --")->install('left-pad');

    chdir($cwd);

    expect(file_get_contents("$app/package.json"))->toBe('{"name": "mine"}');

    unlink("$app/package.json");
    rmdir($app);
});

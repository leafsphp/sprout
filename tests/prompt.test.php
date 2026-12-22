<?php

declare(strict_types=1);

/**
 * Run one prompt in a child process with the given keys piped in, and
 * report how many times the question was drawn and what was answered
 */
function promptWithKeys(string $type, string $keys): array
{
    $script = '
        require "' . dirname(__DIR__) . '/vendor/autoload.php";
        $answers = (new Leaf\Sprout\Prompt([[
            "type" => "' . $type . '",
            "name" => "pick",
            "message" => "Pick",
            "default" => "fallback",
            "choices" => [["title" => "One", "value" => "one"], ["title" => "Two", "value" => "two"]],
        ]]))->ask();
        echo "\nANSWER=" . json_encode($answers["pick"] ?? null);
    ';

    $process = proc_open([PHP_BINARY, '-r', $script], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);

    fwrite($pipes[0], $keys);
    fclose($pipes[0]);

    $output = stream_get_contents($pipes[1]);

    proc_close($process);

    return [
        'drawn' => substr_count($output, "?\033[0m"),
        'answer' => json_decode(substr($output, strrpos($output, 'ANSWER=') + 7), true),
    ];
}

// Windows prompts read a whole line with readline() instead of single keys,
// so the tests that send raw keys and expect an answer only run elsewhere

test('escape on a select leaves the prompt as it is', function () {
    $result = promptWithKeys('select', "\033");

    expect($result['drawn'])->toBe(1)
        ->and($result['answer'])->toBe('one');
})->skipOnWindows();

test('typing on a select does not draw it again', function () {
    expect(promptWithKeys('select', 'a')['drawn'])->toBe(1);
});

test('keys with no meaning are ignored on every prompt', function (string $type) {
    expect(promptWithKeys($type, "\033[H")['drawn'])->toBe(1);
})->with(['select', 'text', 'confirm']);

test('escape is not typed into a text prompt', function () {
    expect(promptWithKeys('text', "\033")['answer'])->toBe('fallback');
})->skipOnWindows();

test('arrow keys still move a select', function () {
    expect(promptWithKeys('select', "\033[B")['answer'])->toBe('two');
})->skipOnWindows();

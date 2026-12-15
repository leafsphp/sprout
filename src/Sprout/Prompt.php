<?php

declare(strict_types=1);

namespace Leaf\Sprout;

class Prompt
{
    protected $questions = [];
    protected $answers = [];

    protected $currentInput = '';

    protected $cursor = 0;

    protected $currentSelection = 0;

    protected $screenLines = 0;

    protected $isWindows = false;

    protected $singlePrompt = false;

    public function __construct(array $prompt)
    {
        $this->questions = $prompt;
        $this->isWindows = PHP_OS_FAMILY === 'Windows';
    }

    public function onError()
    {
        //
    }

    /**
     * Display the prompt and get answers
     * @return mixed The answers
     */
    public function ask()
    {
        if (isset($this->questions['type'])) {
            $this->questions = [$this->questions];
            $this->singlePrompt = true;
        }

        foreach ($this->questions as $key => $prompt) {
            if (is_callable($prompt['type'])) {
                $prompt['type'] = $prompt['type']($this->answers);
            }

            if ($prompt['type'] === null) {
                $this->cursor++;

                continue;
            }

            $this->questions[$this->cursor]['cursor'] = $key;

            if ($prompt['type'] === 'select') {
                $prompt['choices'] = array_values(array_filter($prompt['choices'], function ($choice) {
                    $choice['disabled'] ??= false;

                    if (is_callable($choice['disabled'])) {
                        return !$choice['disabled']($this->answers);
                    }

                    return !$choice['disabled'];
                }));

                $this->questions[$this->cursor]['choices'] = $prompt['choices'];
            }

            $this->renderPrompt($prompt);
            $this->getAnswer($prompt);

            $answer = $this->answers[$key] ?? null;

            if ($answer === null) {
                $this->onError();

                return [];
            }

            if (isset($prompt['name'])) {
                $this->answers[$prompt['name']] = $answer;
            }
        }

        if ($this->singlePrompt) {
            return $this->answers[0];
        }

        return $this->answers;
    }

    protected function renderPrompt($prompt, $rerender = true)
    {
        if (is_callable($prompt['type'])) {
            $prompt['type'] = $prompt['type']($this->answers);
        }

        if ($prompt['type'] === 'select') {
            $this->renderSelectPrompt($prompt, $rerender);

            return;
        }

        if ($prompt['type'] === 'confirm') {
            $this->renderConfirmPrompt($prompt, $rerender);

            return;
        }

        $this->renderTextPrompt($prompt, $rerender);
    }

    protected function getAnswer($prompt)
    {
        $stdin = fopen('php://stdin', 'r');
        $atEof = false;

        if (!$this->isWindows) {
            stream_set_blocking($stdin, false);
            system('stty cbreak -echo');
        }

        while (1) {
            $keyPress = $this->isWindows ? $this->readWindowsInput() : fgets($stdin);

            if (!$this->isWindows) {
                if ($keyPress === false || $keyPress === '') {
                    if (feof($stdin)) {
                        $atEof = true;
                        $keyPress = "\n";
                    } else {
                        usleep(10000);

                        continue;
                    }
                } elseif (strlen($keyPress) > 1 && $keyPress[0] !== "\033") {
                    $line = rtrim($keyPress, "\r\n");

                    if ($line !== '') {
                        $this->currentInput .= $line;
                    }

                    if ($line === $keyPress) {
                        continue;
                    }

                    $keyPress = "\n";
                }
            }

            if ($keyPress || is_numeric($keyPress)) {
                if ($keyPress === "\n" || $keyPress === "\r" || ($prompt['type'] === 'select' && is_numeric($keyPress))) {
                    if ($prompt['type'] === 'select') {
                        $typedChoice = trim($this->currentInput);

                        if (is_numeric($typedChoice)) {
                            $selection = (int) $typedChoice;
                        } elseif ($this->isWindows && is_numeric($keyPress)) {
                            $selection = (int) $keyPress;
                        } else {
                            $selection = $this->currentSelection;
                        }

                        $this->answers[$this->cursor] = $prompt['choices'][$selection]['value']
                            ?? $prompt['choices'][$this->currentSelection]['value'];

                        $this->currentSelection = 0;
                        $this->currentInput = '';
                    } elseif ($prompt['type'] === 'text') {
                        if ($this->currentInput === '') {
                            $this->currentInput = $prompt['default'] ?? '';
                        }

                        if (isset($prompt['validate']) && is_callable($prompt['validate'])) {
                            $validation = $prompt['validate']($this->currentInput, $this->answers);

                            if ($validation !== true && !$atEof) {
                                sprout()->style()->write(PHP_EOL . "\033[31m$validation\033[0m" . PHP_EOL);
                                $this->currentInput = '';
                                $this->renderPrompt($this->questions[$this->cursor], false);

                                continue;
                            }
                        }

                        $this->answers[$this->cursor] = $this->currentInput;
                        $this->currentInput = '';
                    } elseif ($prompt['type'] === 'confirm') {
                        $typed = strtolower(trim($this->currentInput));

                        $this->answers[$this->cursor] = $typed === 'y' || $typed === 'yes'
                            ? true
                            : ($typed === 'n' || $typed === 'no' ? false : ($prompt['default'] ?? false));

                        $this->currentInput = '';
                    }

                    $this->questions[$this->cursor]['answered'] = true;
                    $this->renderPrompt($this->questions[$this->cursor], $prompt['type'] === 'select');
                    $this->cursor++;

                    break;
                } elseif ($keyPress === "\t") {
                    continue;
                } elseif ($keyPress === "\033[A" || $keyPress === 'UP') {
                    if ($prompt['type'] === 'select') {
                        $this->currentSelection = $this->currentSelection === 0 ? count($prompt['choices']) - 1 : $this->currentSelection - 1;
                        $this->renderPrompt($this->questions[$this->cursor], false);
                    }
                } elseif ($keyPress === "\033[B" || $keyPress === 'DOWN') {
                    if ($prompt['type'] === 'select') {
                        $this->currentSelection = $this->currentSelection === count($prompt['choices']) - 1 ? 0 : $this->currentSelection + 1;
                        $this->renderPrompt($this->questions[$this->cursor], false);
                    }
                } elseif ($keyPress === "\033[C") {
                    // right
                } elseif ($keyPress === "\033[D") {
                    // left
                } elseif ($keyPress === "\177" || $keyPress === 'BACKSPACE') {
                    if ($this->currentInput !== '') {
                        $this->currentInput = substr($this->currentInput, 0, -1);
                        $this->renderPrompt($this->questions[$this->cursor], $this->currentInput !== '');
                    }
                } elseif ($keyPress[0] === "\033" || $prompt['type'] === 'select' || (strlen($keyPress) === 1 && ord($keyPress) < 32)) {
                    // Esc, keys with no meaning here (Home, F-keys) and typing
                    // on a select change nothing, so the prompt is left as it is
                    continue;
                } else {
                    if ($prompt['type'] === 'confirm') {
                        $keyPress = strtolower($keyPress);
                        $keyPress = $keyPress === 'y' ? true : ($keyPress === 'n' ? false : '');

                        if ($keyPress !== '') {
                            $this->answers[$this->cursor] = $keyPress;
                            $this->questions[$this->cursor]['answered'] = true;
                            $this->renderPrompt($this->questions[$this->cursor]);
                            $this->cursor++;

                            break;
                        }

                        continue;
                    }

                    $this->currentInput .= $keyPress;
                    $this->renderPrompt($this->questions[$this->cursor]);
                }
            }
        }

        fclose($stdin);

        if (!$this->isWindows) {
            system('stty sane');
        }
    }

    protected function renderTextPrompt($prompt, $rerender = true)
    {
        if ($this->currentInput || !$rerender) {
            echo "\033[1A";
            echo "\033[K";
        }

        if ($prompt['answered'] ?? false) {
            sprout()->style()->write(
                "\033[32m✔\033[0m \033[1;1m{$prompt['message']}:\033[0m \033[90m…\033[0m {$this->answers[$prompt['cursor']]}" . PHP_EOL
            );

            return;
        }

        $output = $this->currentInput ?: (isset($prompt['default']) ? "\033[90m{$prompt['default']}\033[0m" : '');

        sprout()->style()->write(
            "\033[36m?\033[0m \033[1;1m{$prompt['message']}:\033[0m \033[90m›\033[0m $output" . PHP_EOL
        );
    }

    protected function renderConfirmPrompt($prompt, $rerender = true)
    {
        if ($this->currentInput || !$rerender) {
            echo "\033[1A";
            echo "\033[K";
        }

        if ($prompt['answered'] ?? false) {
            echo "\033[1A\033[J";

            $parsedAnswer = $this->answers[$prompt['cursor']] ? 'Yes' : 'No';

            sprout()->style()->write(
                "\033[32m✔\033[0m \033[1;1m{$prompt['message']}:\033[0m \033[90m…\033[0m $parsedAnswer" . PHP_EOL
            );

            return;
        }

        sprout()->style()->write(
            "\033[36m?\033[0m \033[1;1m{$prompt['message']}:\033[0m \033[90m›\033[0m \033[90m(y/N)\033[0m" . PHP_EOL
        );
    }

    protected function renderSelectPrompt($prompt, $rerender = true)
    {
        // die(json_encode($prompt['choices'], JSON_PRETTY_PRINT));
        $move = count($prompt['choices']) + 1;
        $hint = $this->isWindows ? 'Enter selection number. Enter to submit' : 'Use arrow-keys. Return to submit';

        if ($this->currentSelection || !$rerender) {
            echo "\033[{$move}A";
            echo "\033[K";
        }

        if ($prompt['answered'] ?? false) {
            echo "\033[{$move}A\033[J";

            sprout()->style()->write(
                "\033[32m✔\033[0m \033[1;1m{$prompt['message']}:\033[0m › … {$this->answers[$prompt['cursor']]}" . PHP_EOL
            );

            return;
        }

        sprout()->style()->writeln(
            "\033[36m?\033[0m \033[1;1m{$prompt['message']}:\033[0m \033[90m› - $hint.\033[0m"
        );

        foreach ($prompt['choices'] as $key => $option) {
            $selected = $this->currentSelection === $key ? "\033[36m❯\033[0m" : ' ';
            $item = ($this->currentSelection === $key ? "\033[4;1m{$option['title']}\033[0m" : $option['title']) . ($this->isWindows ? " ($key)" : '');

            sprout()->style()->writeln(
                "$selected  $item"
            );
        }
    }

    protected function clearScreen()
    {
        echo "\033c"; // ANSI escape code to clear screen
    }

    protected function readWindowsInput(): string
    {
        // Windows does not support raw stdin reading like Unix, so we use `readline()`
        $char = trim(readline());

        if ($char === '') {
            return "\n"; // Simulate Enter key
        }

        if ($char === "\x08") { // Backspace
            return 'BACKSPACE';
        }

        if ($char === "\xe0") { // Special key indicator (arrows)
            $arrow = fread(STDIN, 1);

            switch ($arrow) {
                case 'H':
                    return 'UP';
                case 'P':
                    return 'DOWN';
                default:
                    return '';
            }
        }

        return $char;
    }

    protected function readKey()
    {
        system('stty -echo'); // Disable terminal echo
        system('stty cbreak'); // Disable line buffering
        $key = fread(STDIN, 1);
        system('stty echo'); // Re-enable terminal echo
        system('stty -cbreak'); // Restore line buffering

        return $key;
    }
}

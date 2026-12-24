<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/**
 * Reads the program's own code and collects the texts meant for people: the ones that go through __(), and the ones
 * that were left in the code.
 */
class TextFinder extends NodeVisitorAbstract
{
    /** @var array<string, string> text => place */
    public array $translated = [];

    /** @var list<string> */
    public array $hardcoded = [];

    /** @var list<string> */
    public array $dynamic = [];

    /** Names that are the same in every language. */
    private const NAMES = ['Error', 'Location', 'Open Sans', 'Source Sans', 'Source Serif', 'Atkinson Hyperlegible'];

    private string $file = '';

    private int $inside = 0;

    public static function inCode(string $code, string $name = 'code'): self
    {
        $finder = new self;
        $finder->read($code, $name);

        return $finder;
    }

    public static function inProgram(): self
    {
        $finder = new self;

        foreach (['app', 'bootstrap/app.php', 'routes'] as $path) {
            $files = is_dir(base_path($path)) ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($path), \FilesystemIterator::SKIP_DOTS)) : [new \SplFileInfo(base_path($path))];

            foreach ($files as $file) {
                $finder->read((string) file_get_contents($file->getPathname()), substr($file->getPathname(), strlen(base_path()) + 1));
            }
        }

        // The views too, as the PHP code that Blade makes of them.
        foreach (File::allFiles(resource_path('views')) as $file) {
            $finder->read(Blade::compileString($file->getContents()), 'resources/views/'.$file->getRelativePathname());
        }

        return $finder;
    }

    private function read(string $code, string $name): void
    {
        $this->file = $name;
        $traverser = new NodeTraverser;
        $traverser->addVisitor($this);
        $traverser->traverse((new ParserFactory)->createForHostVersion()->parse($code) ?? []);
    }

    public function enterNode(Node $node): null
    {
        if (self::isTranslation($node)) {
            /** @var Node\Expr\FuncCall $node */
            $key = $node->getArgs()[0]->value;
            $key instanceof Node\Scalar\String_ ? $this->translated[$key->value] = $this->place($node) : $this->dynamic[] = $this->place($node);
            $this->inside++;
        } elseif (self::bringsOwnWords($node)) {
            $this->hardcoded[] = "{$this->place($node)}: a question with words of its own (Yes, No, Required)";
        } elseif ($node instanceof Node\Scalar\String_ || $node instanceof Node\InterpolatedStringPart) {
            if (! $this->inside && self::looksHuman($node->value)) {
                $this->hardcoded[] = "{$this->place($node)}: {$node->value}";
            }
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if (self::isTranslation($node)) {
            $this->inside--;
        }

        return null;
    }

    private static function isTranslation(Node $node): bool
    {
        return $node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name && in_array($node->name->toString(), ['__', 'trans', 'trans_choice'], true) && ! $node->isFirstClassCallable();
    }

    /**
     * A question on the command line that would show "Yes / No" or "Required." in English.
     */
    private static function bringsOwnWords(Node $node): bool
    {
        if (! $node instanceof Node\Expr\FuncCall || ! $node->name instanceof Node\Name || $node->isFirstClassCallable()) {
            return false;
        }

        $given = [];

        foreach ($node->getArgs() as $argument) {
            $given[$argument->name?->toString()] = $argument->value;
        }

        return match ($node->name->getLast()) {
            'confirm' => ! isset($given['yes'], $given['no']),
            'text', 'password', 'textarea' => ($given['required'] ?? null) instanceof Node\Expr\ConstFetch,
            default => false,
        };
    }

    /**
     * A word starting with a capital, words that introduce something ("by whom: "), a sentence of several words, or anything with an accented letter.
     */
    private static function looksHuman(string $text): bool
    {
        return ! in_array($text, self::NAMES, true)
            && (preg_match('/^\s*\p{Lu}\p{Ll}+(?![\p{L}\\\\\/_-])/u', $text) || preg_match('/\p{Ll}{2,} \p{Ll}{2,} \p{Ll}{2,}/u', $text) || preg_match('/^\p{Ll}[\p{Ll} ]+: $/u', $text) || preg_match('/[^\x00-\x7F]\p{L}|\p{L}[^\x00-\x7F]/u', $text));
    }

    private function place(Node $node): string
    {
        return "{$this->file}:{$node->getStartLine()}";
    }
}

<?php

declare(strict_types=1);

// Minimal webtrees doubles for one visible individual with a narrative note.
namespace Fisharebest\Webtrees\Module {
    class AbstractModule {}
    interface ModuleCustomInterface {}
    interface ModuleBlockInterface {}
    trait ModuleCustomTrait {}
    trait ModuleBlockTrait {}
}

namespace Fisharebest\Webtrees\Contracts {
    interface UserInterface { public const PREF_TREE_ACCOUNT_XREF = 'xref'; }
}

namespace Fisharebest\Webtrees {
    class Tree {
        public function id(): int { return 1; }
        public function getUserPreference(...$args): string { return ''; }
    }
    class Auth { public static function user(): mixed { return null; } }
    class I18N { public static function translate(string $key): string { return $key; } }
    class DB {
        public static function table(string $name): self { return new self(); }
        public function where(...$args): self { return $this; }
        public function pluck(string $column): array { return ['I1']; }
    }
    class Registry {
        public static function container(): self { return new self(); }
        public function get(string $service): self { return $this; }
        public function findByComponent(...$args): self { return $this; }
        public function contains(callable $predicate): bool { return $predicate($this); }
        public function name(): string { return 'notes'; }
        public static function individualFactory(): self { return new self(); }
        public function make(string $xref, Tree $tree): Individual { return new Individual(); }
    }
    class Individual {
        public function canShow(): bool { return true; }
        public function fullName(): string { return 'Ada'; }
        public function url(): string { return '/ada'; }
        public function facts(array $tags): array { return [new NoteFact()]; }
        public function findHighlightedMediaFile(): never { throw new \RuntimeException('Unreadable portrait'); }
    }
    class NoteFact {
        public function target(): mixed { return null; }
        public function value(): string { return 'Ada kept a diary. ' . str_repeat('word ', 50); }
    }
}

namespace {
    function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES); }

    $module = require dirname(__DIR__) . '/module.php';
    $html = $module->getBlock(new \Fisharebest\Webtrees\Tree(), 1, 'tree');
    foreach (['<p class="lead clearfix">Ada kept a diary.</p>', 'href="/ada#tab-notes', '>Read more</a>'] as $expected) {
        if (!str_contains($html, $expected)) {
            throw new \RuntimeException('Missing output after portrait failure: ' . $expected);
        }
    }
    if (str_contains($html, '<img')) {
        throw new \RuntimeException('Unexpected image after portrait failure');
    }
    echo "Passed: an unreadable portrait preserves the excerpt and story link.\n";
    $passage = new ReflectionMethod($module, 'storyPassage');
    $memoir = '<p>Opening.</p><h2>École</h2><figure><p>Caption</p></figure><p>À Paris.</p><p>Later.</p>';
    foreach ([['Memoir', 'Opening.'], ['École', 'À Paris.'], ['Memoir', 'Opening.']] as $turn => $expected) {
        if ($passage->invoke($module, 'Memoir', $memoir, $turn) !== $expected) {
            throw new RuntimeException('Unexpected section or paragraph on turn ' . $turn);
        }
    }
    if ($passage->invoke($module, 'Memoir', '<p>First.</p><p>Second.</p>', 9) !== ['Memoir', 'First. Second.']) {
        throw new RuntimeException('An unstructured story must keep its opening.');
    }
}

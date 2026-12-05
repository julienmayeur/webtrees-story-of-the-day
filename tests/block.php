<?php

declare(strict_types=1);

// Minimal webtrees doubles for one visible individual with a narrative note.
namespace Fisharebest\Webtrees\Module {
    class AbstractModule {
        public function getBlockSetting(int $id, string $key): string {
            return ['languages' => '', 'story_body' => 'An authored story.', 'title' => 'Memoir'][$key];
        }
    }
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
        public function pluck(string $column): array { return Registry::$mixed ? ['I1', 'I2'] : ['I1']; }
        public function orderBy(string $column): self { return $this; }
        public function get(): array { return [(object) ['xref' => 'I1', 'block_id' => 1]]; }
    }
    class Registry {
        public static bool $mixed = false;
        public static function container(): self { return new self(); }
        public function get(string $service): self { return $this; }
        public function findByComponent(...$args): self { return $this; }
        public function contains(callable $predicate): bool { return $predicate($this) || (self::$mixed && $predicate(new class { public function name(): string { return 'stories'; } })); }
        public function name(): string { return 'notes'; }
        public static function individualFactory(): self { return new self(); }
        public function make(string $xref, Tree $tree): Individual { return new Individual($xref); }
    }
    class Individual {
        public function __construct(private string $id) {}
        public function canShow(): bool { return true; }
        public function fullName(): string { return $this->id === 'I1' ? 'Ada' : 'Ben'; }
        public function url(): string { return $this->id === 'I1' ? '/ada' : '/ben'; }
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
    \Fisharebest\Webtrees\Registry::$mixed = true;
    $render = new ReflectionMethod($module, 'renderStory');
    foreach ([['Ada', 'Memoir'], ['Ben', 'From the notes'], ['Ada', 'From the notes'], ['Ben', 'From the notes'], ['Ada', 'Memoir']] as $day => [$name, $title]) {
        $card = $render->invoke($module, new \Fisharebest\Webtrees\Tree(), $day);
        if (!str_contains($card, '<a href="/' . strtolower($name) . '">' . $name . '</a></h2>') || !str_contains($card, '>' . $title . '</h3>')) {
            throw new RuntimeException('Unexpected person or text on day ' . $day);
        }
    }
    $tree = new \Fisharebest\Webtrees\Tree();
    $today = $render->invoke($module, $tree, 10, 7, ['route' => '/tree/example']);
    $next = $render->invoke($module, $tree, 10, 7, ['story_next_7' => '10-1']);
    if (!str_contains($today, '?route=%2Ftree%2Fexample&amp;story_next_7=10-1#story-of-the-day-7')
        || !str_contains($next, '>Ben</a></h2>') || str_contains($next, '>Discover another<')) {
        throw new RuntimeException('Discovery must preserve the route and stop at the last person.');
    }
    foreach (['9-1', '10-2', ['bad']] as $invalid) {
        if (!str_contains($render->invoke($module, $tree, 10, 7, ['story_next_7' => $invalid]), '>Ada</a></h2>')) {
            throw new RuntimeException('Invalid or expired discovery cursor.');
        }
    }
    \Fisharebest\Webtrees\Registry::$mixed = false;
    if (str_contains($module->getBlock($tree, 7, 'tree'), '>Discover another<')) {
        throw new RuntimeException('A single person must not show a discovery link.');
    }
}

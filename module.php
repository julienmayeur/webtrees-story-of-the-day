<?php

declare(strict_types=1);

use Fisharebest\Webtrees\{Auth, DB, I18N, Registry, Tree};
use Fisharebest\Webtrees\Module\{AbstractModule, ModuleBlockInterface, ModuleBlockTrait, ModuleCustomInterface, ModuleCustomTrait, ModuleTabInterface};
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\RelationshipsChartModule;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Services\ModuleService;

return new class extends AbstractModule implements ModuleCustomInterface, ModuleBlockInterface {
    use ModuleCustomTrait;
    use ModuleBlockTrait;

    public function customModuleVersion(): string { return '1.2.2'; }
    public function customModuleAuthorName(): string { return 'Julien Mayeur'; }
    public function customModuleSupportUrl(): string { return 'https://github.com/julienmayeur/webtrees-story-of-the-day/issues'; }

    public function customTranslations(string $language): array
    {
        $keys = ['Story of the day', 'Discover a person through their stories and notes.', 'Read more', 'Relationship to me', 'From the notes', 'Discover another'];
        $labels = match (strtolower(substr($language, 0, 2))) {
            'fr' => ['Histoire du jour', 'Découvrez une personne à travers ses histoires et ses notes.', 'Lire la suite', 'Voir mon lien de parenté', 'Extrait des notes', 'Découvrir une autre personne'],
            'de' => ['Geschichte des Tages', 'Entdecken Sie eine Person anhand ihrer Geschichten und Notizen.', 'Weiterlesen', 'Verwandtschaft mit mir', 'Aus den Notizen', 'Weitere Person entdecken'],
            'es' => ['Historia del día', 'Descubre a una persona a través de sus historias y notas.', 'Seguir leyendo', 'Ver mi parentesco', 'De las notas', 'Descubrir otra persona'],
            'it' => ['Storia del giorno', 'Scopri una persona attraverso le sue storie e note.', 'Continua a leggere', 'Vedi la parentela', 'Dalle note', 'Scopri un’altra persona'],
            'nl' => ['Verhaal van de dag', 'Ontdek een persoon via verhalen en notities.', 'Lees verder', 'Bekijk mijn verwantschap', 'Uit de notities', 'Ontdek iemand anders'],
            default => [],
        };
        return $labels ? array_combine($keys, $labels) : [];
    }

    public function title(): string { return I18N::translate('Story of the day'); }
    public function description(): string { return I18N::translate('Discover a person through their stories and notes.'); }
    public function isUserBlock(): bool { return true; }
    public function isTreeBlock(): bool { return true; }
    public function loadAjax(): bool { return false; }

    private function plainText(string $html): string
    {
        $html = preg_replace('~</(?:p|div|li|h[1-6])>|<br\s*/?>~i', ' ', $html);
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function storyPassage(string $title, string $html, int $turn): array
    {
        $fallback = [$title, $this->plainText($html)];
        if (!preg_match('/<h[1-6]\b/i', $html) || !class_exists(\DOMDocument::class)) {
            return $fallback;
        }
        $doc = new \DOMDocument();
        if (!$doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return $fallback;
        }
        $xpath = new \DOMXPath($doc);
        $nodes = $xpath->query('//*[self::p or self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][not(ancestor::figure or ancestor::table or ancestor::blockquote)]');
        $passages = [];
        $heading = $title;
        foreach ($nodes as $node) {
            $text = $this->plainText($doc->saveHTML($node));
            if ($node->nodeName !== 'p') {
                $heading = $text;
            } elseif ($heading !== '' && $text !== '') {
                $passages[] = [$heading, $text];
                $heading = '';
            }
        }
        return $passages ? $passages[$turn % count($passages)] : $fallback;
    }

    private function thumbnail(?\Fisharebest\Webtrees\MediaFile $file): string
    {
        if (!$file || !$file->media()->canShow() || $file->isExternal() || !$file->isImage() || !$file->fileExists()) {
            return '';
        }

        return $file->displayImage(80, 80, 'crop', ['class' => 'rounded', 'width' => 80, 'height' => 80]);
    }

    private function storyPhoto(string $html, Tree $tree): string
    {
        if (stripos($html, '<img') === false) {
            return '';
        }

        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        foreach ($doc->getElementsByTagName('img') as $img) {
            $query = parse_url($img->getAttribute('src'), PHP_URL_QUERY);
            if (!is_string($query)) {
                continue;
            }
            parse_str($query, $params);
            if (!is_string($params['xref'] ?? null) || !is_string($params['fact_id'] ?? null)) {
                continue;
            }
            // Resolve the native thumbnail against visible media in the selected tree.
            // Never embed or fetch the URL supplied by the story.
            $media = Registry::mediaFactory()->make($params['xref'], $tree);
            if (!$media || !$media->canShow()) {
                continue;
            }
            foreach ($media->mediaFiles() as $file) {
                if ($file->factId() === $params['fact_id']) {
                    $photo = $this->thumbnail($file);
                    if ($photo !== '') {
                        return $photo;
                    }
                }
            }
        }
        return '';
    }

    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        try {
            return $this->renderStory($tree, intdiv(time(), 86400), $block_id, $_GET);
        } catch (\Throwable $error) {
            error_log('Story of the Day: block unavailable (' . get_class($error) . ')');
            return '';
        }
    }

    private function renderStory(Tree $tree, int $day, int $blockId = 0, array $query = []): string
    {
        $modules = Registry::container()->get(ModuleService::class);
        $tabs = $modules->findByComponent(ModuleTabInterface::class, $tree, Auth::user());
        $stories = [];
        if ($tabs->contains(fn ($tab) => $tab->name() === 'stories')) {
            $rows = DB::table('block')->where('module_name', 'stories')
                ->where('gedcom_id', $tree->id())->orderBy('block_id')->get();
            foreach ($rows as $row) {
                $id = (int) $row->block_id;
                $languages = $this->getBlockSetting($id, 'languages');
                if ($languages === '' || in_array(I18N::languageTag(), explode(',', $languages), true)) {
                    $stories[$row->xref][] = $id;
                }
            }
        }
        $hasNotes = $tabs->contains(fn ($tab) => $tab->name() === 'notes');
        $pool = $stories;
        if ($hasNotes) {
            // Only shortlist IDs from raw data. Obtain every displayed note through the privacy-aware facts API.
            $ids = DB::table('individuals')->where('i_file', $tree->id())
                ->where('i_gedcom', 'like', "%\n1 NOTE%")->pluck('i_id');
            foreach ($ids as $xref) {
                $pool[$xref] ??= [];
            }
        }
        ksort($pool, SORT_STRING);
        $eligible = [];
        foreach ($pool as $xref => $ids) {
            $person = Registry::individualFactory()->make((string) $xref, $tree);
            if (!$person || !$person->canShow()) {
                continue;
            }
            $items = [];
            foreach ($ids as $id) {
                $text = $this->plainText($this->getBlockSetting($id, 'story_body'));
                if ($text !== '') {
                    $items[] = [$this->getBlockSetting($id, 'title'), $text, $person->url() . '#tab-stories', $id];
                }
            }
            if ($hasNotes) {
                foreach ($person->facts(['NOTE']) as $fact) {
                    $target = $fact->target();
                    $text = $fact->value();
                    $url = $person->url() . '#tab-notes';
                    if ($target instanceof Note && $target->canShow()) {
                        $text = $target->getNote();
                        $url = $target->url();
                    } elseif ($target !== null || str_starts_with($text, '@')) {
                        continue;
                    }
                    $text = $this->plainText($text);
                    if (count(explode(' ', $text)) >= 25) {
                        $items[] = [I18N::translate('From the notes'), $text, $url, null];
                    }
                }
            }
            if ($items) {
                $eligible[] = [$person, $items];
            }
        }
        if (!$eligible) {
            return '';
        }
        $key = 'story_next_' . $blockId;
        $anchor = 'story-of-the-day-' . $blockId;
        $offset = 0;
        $cursor = $query[$key] ?? '';
        if (is_string($cursor) && preg_match('/^(\d+)-(\d+)$/D', $cursor, $parts) && $parts[1] === (string) $day && (int) $parts[2] < count($eligible)) {
            $offset = (int) $parts[2];
        }
        $selectionDay = $day + $offset;
        [$person, $items] = $eligible[$selectionDay % count($eligible)];
        [$title, $text, $url, $storyId] = $items[intdiv($selectionDay, count($eligible)) % count($items)];
        if ($storyId !== null) {
            [$title, $text] = $this->storyPassage($title, $this->getBlockSetting($storyId, 'story_body'), intdiv(intdiv($selectionDay, count($eligible)), count($items)));
        }
        $words = explode(' ', $text);
        $excerpt = implode(' ', array_slice($words, 0, 45));
        if (count($words) > 45 && !preg_match('/[.!?。！？][”»")]*$/u', $excerpt)) {
            $excerpt = preg_match('/^(.+[.!?。！？][”»")]*)(?=\s)/u', $excerpt, $match)
                ? $match[1]
                : $excerpt . '…';
        }
        // Text fragments can locate the passage even when several entries share one tab.
        $url .= (str_contains($url, '#') ? '' : '#') . ':~:text=' . rawurlencode(implode(' ', array_slice($words, 0, 8)));
        $photo = '';
        try {
            if ($storyId !== null) {
                $photo = $this->storyPhoto($this->getBlockSetting($storyId, 'story_body'), $tree);
            }
        } catch (\Throwable $error) {
            error_log('Story of the Day: story image unavailable (' . get_class($error) . ')');
        }
        if ($photo === '') {
            try {
                $photo = $this->thumbnail($person->findHighlightedMediaFile());
            } catch (\Throwable $error) {
                error_log('Story of the Day: portrait unavailable (' . get_class($error) . ')');
            }
        }
        if ($photo !== '') {
            $photo = '<span class="float-end ms-2 mb-1">' . $photo . '</span>';
        }
        $links = '<a href="' . e($url) . '">' . e(I18N::translate('Read more')) . '</a>';
        $myXref = $tree->getUserPreference(Auth::user(), UserInterface::PREF_TREE_ACCOUNT_XREF);
        if ($myXref !== '' && $myXref !== $person->xref()) {
            $me = Registry::individualFactory()->make($myXref, $tree);
            $chart = $modules->findByComponent(ModuleChartInterface::class, $tree, Auth::user())
                ->first(fn ($module) => $module instanceof RelationshipsChartModule);
            if ($me instanceof Individual && $me->canShow() && $chart) {
                $link = $chart->chartUrl($me, ['xref2' => $person->xref()]);
                $links .= ' · <a href="' . e($link) . '">' . e(I18N::translate('Relationship to me')) . '</a>';
            }
        }
        if ($offset + 1 < count($eligible)) {
            $query[$key] = $day . '-' . ($offset + 1);
            $nextUrl = '?' . http_build_query($query) . '#' . $anchor;
            $links .= ' · <a class="small" href="' . e($nextUrl) . '">' . e(I18N::translate('Discover another')) . '</a>';
        }
        return '<article id="' . $anchor . '" class="card mb-3"><div class="card-body p-4"><small>' . e($this->title())
            . '</small><h2 class="mt-2"><a href="' . e($person->url()) . '">' . $person->fullName()
            . '</a></h2><h3 class="h5">' . e($title) . '</h3><p class="lead clearfix">' . $photo . e($excerpt)
            . '</p>' . $links . '</div></article>';
    }
};

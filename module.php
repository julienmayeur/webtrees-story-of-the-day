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

    public function customModuleVersion(): string { return '1.0.1'; }
    public function customModuleAuthorName(): string { return 'Julien Mayeur'; }
    public function customModuleSupportUrl(): string { return 'https://github.com/julienmayeur/webtrees-story-of-the-day/issues'; }

    public function customTranslations(string $language): array
    {
        $keys = ['Story of the day', 'Discover a person through their stories and notes.', 'Read more', 'Relationship to me', 'From the notes'];
        $labels = match (strtolower(substr($language, 0, 2))) {
            'fr' => ['Histoire du jour', 'Découvrez une personne à travers ses histoires et ses notes.', 'Lire la suite', 'Voir mon lien de parenté', 'Extrait des notes'],
            'de' => ['Geschichte des Tages', 'Entdecken Sie eine Person anhand ihrer Geschichten und Notizen.', 'Weiterlesen', 'Verwandtschaft mit mir', 'Aus den Notizen'],
            'es' => ['Historia del día', 'Descubre a una persona a través de sus historias y notas.', 'Seguir leyendo', 'Ver mi parentesco', 'De las notas'],
            'it' => ['Storia del giorno', 'Scopri una persona attraverso le sue storie e note.', 'Continua a leggere', 'Vedi la parentela', 'Dalle note'],
            'nl' => ['Verhaal van de dag', 'Ontdek een persoon via verhalen en notities.', 'Lees verder', 'Bekijk mijn verwantschap', 'Uit de notities'],
            default => [],
        };
        return $labels ? array_combine($keys, $labels) : [];
    }

    public function title(): string { return I18N::translate('Story of the day'); }
    public function description(): string { return I18N::translate('Discover a person through their stories and notes.'); }
    public function isUserBlock(): bool { return true; }
    public function isTreeBlock(): bool { return true; }
    public function loadAjax(): bool { return true; }

    private function plainText(string $html): string
    {
        $html = preg_replace('~</(?:p|div|li|h[1-6])>|<br\s*/?>~i', ' ', $html);
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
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
                    $items[] = [$this->getBlockSetting($id, 'title'), $text, $person->url() . '#tab-stories'];
                }
            }
            if (!$items && $hasNotes) {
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
                        $items[] = [I18N::translate('From the notes'), $text, $url];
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
        $day = intdiv(time(), 86400);
        [$person, $items] = $eligible[$day % count($eligible)];
        [$title, $text, $url] = $items[intdiv($day, count($eligible)) % count($items)];
        $words = explode(' ', $text);
        $excerpt = implode(' ', array_slice($words, 0, 65)) . (count($words) > 65 ? '…' : '');
        // Text fragments can locate the passage even when several entries share one tab.
        $url .= (str_contains($url, '#') ? '' : '#') . ':~:text=' . rawurlencode(implode(' ', array_slice($words, 0, 8)));
        $photo = $person->findHighlightedMediaFile()?->displayImage(112, 112, 'contain', ['class' => 'rounded mb-2']) ?? '';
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
        return '<article class="card mb-3"><div class="card-body p-4"><small>' . e($this->title())
            . '</small><div class="mt-2">' . $photo . '</div><h2>' . $person->fullName()
            . '</h2><h3 class="h5">' . e($title) . '</h3><p class="lead">' . e($excerpt)
            . '</p>' . $links . '</div></article>';
    }
};

<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Parses and structures raw HTML dish descriptions into readable editorial blocks
 * (intro, serving highlight, prep time highlight, ingredient list, and flavor notes).
 */
class ProductContentFormatter
{
    /**
     * Format raw product HTML content into structured view data.
     *
     * @return array{
     *     empty: bool,
     *     structured: bool,
     *     title: string,
     *     intro: ?string,
     *     serving: ?string,
     *     prep_time: ?string,
     *     ingredients: array<int, string>,
     *     flavor: ?string,
     *     fallback_html: string
     * }
     */
    public function format(?string $content, string $productName = ''): array
    {
        $cleanHtml = $this->stripEmojis((string) $content);
        $plainCheck = trim(strip_tags(html_entity_decode($cleanHtml, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($plainCheck === '') {
            return $this->unstructuredResult($productName, '', true);
        }

        $blocks = $this->extractBlocks($cleanHtml);
        if (empty($blocks)) {
            return $this->unstructuredResult($productName, $cleanHtml, false);
        }

        $sections = $this->assignSections($blocks);
        if ($sections['has_unrecognized_heading']) {
            return $this->unstructuredResult($productName, $this->cleanFallbackHtml($cleanHtml), false);
        }

        $introParagraphs = $sections['intro'];
        $ingredientsText = implode(' ', $sections['ingredients']);
        $servingText = implode(' ', $sections['serving']);
        $prepTimeText = implode(' ', $sections['prep_time']);
        $flavorParagraphs = $sections['flavor'];
        $explicitIngredientItems = $sections['ingredient_list'];

        // Split combined prose paragraphs into structured parts when explicit headings are absent
        $remainingIntro = [];
        foreach ($introParagraphs as $idx => $paragraph) {
            $sentences = $this->splitSentences($paragraph);
            $keptSentences = [];

            foreach ($sentences as $sentenceIdx => $sentence) {
                if ($servingText === '' && $this->looksLikeServingSentence($sentence)) {
                    $servingText = $sentence;
                    continue;
                }
                if ($prepTimeText === '' && $this->looksLikePrepTimeSentence($sentence)) {
                    $prepTimeText = $sentence;
                    continue;
                }
                if (empty($explicitIngredientItems) && $this->looksLikeIngredientSentence($sentence)) {
                    if ($ingredientsText === '') {
                        $ingredientsText = $sentence;
                    }
                    continue;
                }
                if (
                    empty($flavorParagraphs)
                    && (!empty($keptSentences) || $idx > 0)
                    && $sentenceIdx === count($sentences) - 1
                    && $this->looksLikeFlavorSentence($sentence)
                ) {
                    $flavorParagraphs[] = $sentence;
                    continue;
                }
                $keptSentences[] = $sentence;
            }

            if (!empty($keptSentences)) {
                $remainingIntro[] = implode(' ', $keptSentences);
            }
        }
        $introParagraphs = $remainingIntro;

        // Move a standalone closing wrap-up paragraph to flavor if no flavor exists yet
        if (empty($flavorParagraphs) && count($introParagraphs) >= 2) {
            $last = $introParagraphs[count($introParagraphs) - 1];
            if ($this->looksLikeFlavorSentence($last) || mb_strlen($last) > 40) {
                $flavorParagraphs[] = array_pop($introParagraphs);
            }
        }

        // Capture secondary sensory/flavor commentary inside ingredients section when flavor is empty
        if (empty($flavorParagraphs) && $ingredientsText !== '') {
            $ingSentences = $this->splitSentences($ingredientsText);
            if (count($ingSentences) >= 2 && preg_match('/^(?:Khi\s+|Với\s+|Hương\s*vị|Mùi\s*vị)/iu', $ingSentences[1])) {
                $flavorParagraphs[] = $ingSentences[1];
            }
        }

        $serving = $servingText !== '' ? $this->extractServing($servingText) : null;
        $prepTime = $prepTimeText !== '' ? $this->extractPrepTime($prepTimeText) : null;
        [$ingredients, $trailingFlavor] = $this->extractIngredients($ingredientsText, $explicitIngredientItems);

        if (empty($flavorParagraphs) && $trailingFlavor !== null) {
            $flavorParagraphs[] = $trailingFlavor;
        }

        $intro = !empty($introParagraphs) ? implode("\n\n", $introParagraphs) : null;
        $flavor = !empty($flavorParagraphs) ? implode("\n\n", $flavorParagraphs) : null;

        if ($intro === null && $flavor !== null) {
            $intro = $flavor;
            $flavor = null;
        }

        return [
            'empty' => false,
            'structured' => true,
            'title' => $productName,
            'intro' => $intro,
            'serving' => $serving,
            'prep_time' => $prepTime,
            'ingredients' => $ingredients,
            'flavor' => $flavor,
            'fallback_html' => $cleanHtml,
        ];
    }

    private function unstructuredResult(string $productName, string $fallbackHtml, bool $empty): array
    {
        return [
            'empty' => $empty,
            'structured' => false,
            'title' => $productName,
            'intro' => null,
            'serving' => null,
            'prep_time' => null,
            'ingredients' => [],
            'flavor' => null,
            'fallback_html' => $fallbackHtml,
        ];
    }

    /**
     * Extract ordered content blocks (heading, paragraph, list) from HTML.
     *
     * @return array<int, array{type: string, text?: string, items?: array<int, string>}>
     */
    private function extractBlocks(string $html): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<?xml encoding="utf-8" ?><div id="root">' . $html . '</div>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('root');
        if (!$root) {
            return [];
        }

        $blocks = [];
        $this->collectNodeBlocks($root, $blocks);

        return $blocks;
    }

    private function collectNodeBlocks(DOMNode $parent, array &$blocks): void
    {
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $text = $this->normalizeText($node->textContent ?? '');
                if ($text !== '') {
                    $blocks[] = ['type' => 'paragraph', 'text' => $text];
                }
                continue;
            }

            if (!($node instanceof DOMElement)) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (preg_match('/^h[1-6]$/', $tag)) {
                $text = $this->normalizeText($node->textContent ?? '');
                if ($text !== '') {
                    $blocks[] = ['type' => 'heading', 'text' => $text];
                }
                continue;
            }

            if ($tag === 'ul' || $tag === 'ol') {
                $items = [];
                foreach ($node->getElementsByTagName('li') as $li) {
                    $itemText = $this->normalizeText($li->textContent ?? '');
                    if ($itemText !== '') {
                        $items[] = $itemText;
                    }
                }
                if (!empty($items)) {
                    $blocks[] = ['type' => 'list', 'items' => $items];
                }
                continue;
            }

            if ($tag === 'p') {
                $text = $this->normalizeText($node->textContent ?? '');
                if ($text === '') {
                    continue;
                }
                if ($this->isStandaloneStrongParagraph($node, $text)) {
                    $blocks[] = ['type' => 'heading', 'text' => $text];
                } else {
                    $blocks[] = ['type' => 'paragraph', 'text' => $text];
                }
                continue;
            }

            $this->collectNodeBlocks($node, $blocks);
        }
    }

    private function isStandaloneStrongParagraph(DOMElement $p, string $fullText): bool
    {
        $strongs = $p->getElementsByTagName('strong');
        if ($strongs->length !== 1) {
            return false;
        }
        $strongText = $this->normalizeText($strongs->item(0)?->textContent ?? '');

        return $strongText !== '' && $strongText === $fullText;
    }

    private function assignSections(array $blocks): array
    {
        $sections = [
            'intro' => [],
            'ingredients' => [],
            'ingredient_list' => [],
            'serving' => [],
            'prep_time' => [],
            'flavor' => [],
            'has_unrecognized_heading' => false,
        ];

        $current = 'intro';

        foreach ($blocks as $idx => $block) {
            if ($block['type'] === 'heading') {
                $heading = $block['text'];
                if ($idx === 0 && preg_match('/^Giới thiệu\b/iu', $heading)) {
                    $current = 'intro';
                    continue;
                }
                if (preg_match('/^Thành\s*phần\b/iu', $heading)) {
                    $current = 'ingredients';
                    continue;
                }
                if (preg_match('/^Số\s*lượng\b/iu', $heading)) {
                    $current = 'serving';
                    continue;
                }
                if (preg_match('/^Thời\s*gian\b/iu', $heading)) {
                    $current = 'prep_time';
                    continue;
                }
                if (preg_match('/^(Thông\s*tin|Mô\s*tả)\b/iu', $heading)) {
                    $current = 'intro';
                    continue;
                }
                if (preg_match('/^(Hương\s*vị|Thưởng\s*thức)\b/iu', $heading)) {
                    $current = 'flavor';
                    continue;
                }

                $sections['has_unrecognized_heading'] = true;
                return $sections;
            }

            if ($block['type'] === 'list') {
                if ($current === 'ingredients' || empty($sections['ingredient_list'])) {
                    $sections['ingredient_list'] = array_merge($sections['ingredient_list'], $block['items']);
                }
                continue;
            }

            $text = $block['text'];

            if (preg_match('/^(Thông\s*tin|Mô\s*tả)\s*:\s*(.+)$/iu', $text, $m)) {
                $sections['intro'][] = trim($m[2]);
                $current = 'intro';
                continue;
            }
            if (preg_match('/^Thành\s*phần(?:\s+nguyên\s*liệu)?\s*:\s*(.+)$/iu', $text, $m)) {
                $sections['ingredients'][] = trim($m[1]);
                $current = 'ingredients';
                continue;
            }
            if (preg_match('/^Số\s*lượng(?:\s+người(?:\s+(?:ăn|uống|dùng|thưởng\s*thức))?)?\s*:\s*(.+)$/iu', $text, $m)) {
                $sections['serving'][] = trim($m[1]);
                $current = 'serving';
                continue;
            }
            if (preg_match('/^Thời\s*gian(?:\s+(?:hoàn\s*tất(?:\s*món)?|chế\s*biến|chuẩn\s*bị|thưởng\s*thức|sử\s*dụng))?\s*:\s*(.+)$/iu', $text, $m)) {
                $sections['prep_time'][] = trim($m[1]);
                $current = 'prep_time';
                continue;
            }

            if ($current === 'prep_time' && !empty($sections['prep_time'])) {
                $sections['flavor'][] = $text;
                $current = 'flavor';
                continue;
            }

            if ($current === 'serving' && !empty($sections['serving']) && $this->looksLikePrepTimeSentence($text)) {
                $sections['prep_time'][] = $text;
                $current = 'prep_time';
                continue;
            }

            $sections[$current][] = $text;
        }

        return $sections;
    }

    private function looksLikeIngredientSentence(string $sentence): bool
    {
        return (bool) preg_match(
            '/^(?:Thành\s*phần|Nguyên\s*liệu|Được\s+(?:làm|chế\s*biến|pha\s*chế|sản\s*xuất|chiết\s*xuất)\s+từ|Món(?:\s+ăn)?(?:\s+này)?\s+(?:thường\s+)?(?:bao\s*gồm|chủ\s*yếu\s+bao\s*gồm|được\s+làm\s+từ|chế\s*biến\s+từ|sử\s*dụng))/iu',
            $sentence
        );
    }

    private function looksLikeServingSentence(string $sentence): bool
    {
        return (bool) preg_match(
            '/(?:(?:phục\s*vụ|dành|phù\s*hợp|thích\s*hợp|đủ|dùng)\s+cho(?:\s+từ|\s+khoảng)?\s+\d+|cho\s+\d+\s*(?:đến|-|–)\s*\d+\s*người|chai\s+\d+\s*ml)/iu',
            $sentence
        );
    }

    private function looksLikePrepTimeSentence(string $sentence): bool
    {
        return (bool) preg_match('/^Thời\s*gian\b/iu', $sentence)
            || (bool) preg_match('/(?:hoàn\s*tất|chuẩn\s*bị|chế\s*biến).*?\d+[\d,\.\-\s]*(?:phút|giờ|tiếng)/iu', $sentence);
    }

    private function looksLikeFlavorSentence(string $sentence): bool
    {
        return (bool) preg_match(
            '/^(?:Hương\s*vị\b|Với\s+(?:vị|lớp|hương|sự)|Tóm\s*lại\b)|không\s+chỉ\s+(?:là|đơn\s+thuần|mang\s+lại|giúp).*?\bmà\s+còn\b/iu',
            $sentence
        );
    }

    private function extractServing(string $text): ?string
    {
        if (preg_match('/(\d+)\s*(?:đến|-|–|~)\s*(\d+)\s*người/iu', $text, $m)) {
            return $m[1] . '–' . $m[2] . ' người';
        }
        if (preg_match('/(\d+)\s*người/iu', $text, $m)) {
            return $m[1] . ' người';
        }
        if (preg_match('/một\s+người/iu', $text)) {
            return '1 người';
        }
        if (preg_match('/bất\s*kỳ\s+số\s*lượng\s+người/iu', $text)) {
            return 'Linh hoạt theo nhóm';
        }
        if (preg_match('/(\d+\s*ml)/iu', $text, $m)) {
            return 'Dung tích ' . $m[1];
        }

        return null;
    }

    private function extractPrepTime(string $text): ?string
    {
        if (preg_match('/\b1\s*(?:đến|-|–)\s*1[.,]5\s*giờ\b/iu', $text)) {
            return '60–90 phút';
        }
        if (preg_match('/(\d+)\s*phút\s*(?:đến|-|–)\s*(\d+)\s*giờ/iu', $text, $m)) {
            return $m[1] . ' phút – ' . $m[2] . ' giờ';
        }
        if (preg_match('/(\d+)\s*(?:đến|-|–|~)\s*(\d+)\s*phút/iu', $text, $m)) {
            return $m[1] . '–' . $m[2] . ' phút';
        }
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:đến|-|–|~)\s*(\d+(?:[.,]\d+)?)\s*giờ/iu', $text, $m)) {
            return $m[1] . '–' . $m[2] . ' giờ';
        }
        if (preg_match('/(?:khoảng|chỉ(?:\s+mất)?|tầm)\s*(\d+)\s*phút/iu', $text, $m)) {
            return $m[1] . ' phút';
        }
        if (preg_match('/(\d+)\s*(?:đến|-|–|~)\s*(\d+)\s*ngày/iu', $text, $m)) {
            return $m[1] . '–' . $m[2] . ' ngày';
        }
        if (preg_match('/vài\s*phút/iu', $text)) {
            return 'Vài phút';
        }
        if (preg_match('/ngay\s*(?:tức\s*thì|lập\s*tức|bất\s*cứ)/iu', $text)) {
            return 'Phục vụ ngay';
        }
        if (preg_match('/rất\s*nhanh|linh\s*hoạt/iu', $text)) {
            return 'Nhanh chóng';
        }

        return null;
    }

    /**
     * Turn prose ingredient description into clean bullet items and optional trailing flavor clause.
     *
     * @return array{0: array<int, string>, 1: ?string}
     */
    private function extractIngredients(string $text, array $explicitList): array
    {
        if (!empty($explicitList)) {
            $cleaned = array_values(array_filter(array_map([$this, 'formatIngredientItem'], $explicitList)));
            return [$cleaned, null];
        }

        $text = trim($text);
        if ($text === '') {
            return [[], null];
        }

        $sentences = $this->splitSentences($text);
        $primary = $sentences[0] ?? $text;
        $trailingFlavor = null;

        // Split comma-spliced sensory / nutritional commentary ("..., mang lại...", "..., món nước này chứa...")
        if (preg_match('/^(.+?),\s*((?:món\s+nước\s+này|cà\s*phê|cafe|bạc\s*xỉu|nước\s+(?:ép|dừa)|.*?\bkhông\s+chỉ\b|mang\s+lại\s+hương\s+vị|làm\s+nổi\s+bật|giữ\s+nguyên\s+vị|giúp\s+làm|đặc\s+biệt\s+phù\s+hợp).*)$/iu', $primary, $cm)) {
            $primary = trim($cm[1]);
            $trailingFlavor = $this->formatIngredientItem(trim($cm[2])) . '.';
        }

        // Extract clause after introduction verb
        if (preg_match('/^.*?(?:thường\s+)?(?:bao\s*gồm|chủ\s*yếu\s+(?:bao\s*gồm|gồm)|gồm\s*có|gồm|sử\s*dụng|làm\s+từ|chế\s*biến\s+từ|pha\s*chế\s+từ|sản\s*xuất\s+từ|chiết\s*xuất\s+từ|trộn\s+cùng)\s+(?:các\s+(?:nguyên\s*liệu|thành\s*phần)(?:\s+(?:chính|phong\s*phú))?(?:\s+(?:như|là))?\s*)?(.+)$/iu', $primary, $m)) {
            $listBody = $m[1];
        } else {
            $listBody = $primary;
        }

        // Remove preparation step verbs mid-sentence while keeping following ingredients (e.g. "#55 Dạ dày lợn...")
        $listBody = preg_replace('/,?\s*sau\s+(?:đó|khi\s+chế\s*biến(?:\s+sẽ)?)\s+(?:được\s+)?(?:nấu\s+chín\s+và\s+om|tẩm\s+ướp|ướp|quay|phơi|chế\s*biến)\s+(?:cùng\s+(?:với\s+)?|với\s+|đến\s+khi\s+)?/iu', ', ', $listBody);
        $listBody = preg_replace('/^(?:chủ\s*yếu\s+(?:chỉ\s+)?(?:là|bao\s*gồm)|chỉ\s+bao\s*gồm|phần\s+|những\s+(?:quả|con|miếng)\s+|các\s+loại(?:\s+(?:rau\s*củ(?:\s*quả)?|thảo\s*dược(?:\s*thiên\s*nhiên)?|nguyên\s*liệu))?\s+như)\s*/iu', '', trim($listBody));

        // Trim trailing purpose / preparation / marketing / purification clauses
        $listBody = preg_replace('/[,.]?\s*(?:tất\s+cả\s+(?:đều|được\s+trộn)|trộn\s+lẫn\s+với\s+nhau|trải\s+qua\s+quá\s+trình|để\s+loại\s+bỏ|tạo\s+nên|để\s+tăng|nhằm\s+tăng|để\s+tạo|tạo\s+thêm|tạo\s+độ|rất\s+tốt|nổi\s+bật\s+với|có\s+tác\s+dụng|cải\s+thiện|cung\s+cấp\s+vitamin|giúp\s+|sau\s+đó\s+(?:quay|phơi|sấy)|không\s+có\s+thêm|và\s+có\s+thể\s+(?:thêm|được)).*$/iu', '', $listBody);
        $listBody = preg_replace('/(?:\s+(?:và|với|cùng))+$/iu', '', rtrim($listBody, " \t\n\r\0\x0B.,;"));

        // Protect parenthesized text before normalizing connectors
        $parenMap = [];
        $listBody = preg_replace_callback('/\([^)]*\)/u', function ($match) use (&$parenMap) {
            $token = '__PAREN_' . count($parenMap) . '__';
            $parenMap[$token] = $match[0];
            return $token;
        }, $listBody);

        // Normalize connectors into commas outside parentheses
        $normalized = preg_replace('/,?\s*(?:kết\s+hợp|hòa\s+quyện|phối\s+hợp)\s+(?:cùng\s+)?(?:với\s+)?/iu', ', ', $listBody);
        $normalized = preg_replace('/,?\s*(?:cùng\s+với|kèm\s+(?:theo\s+)?|cũng\s+như|cùng)\s+/iu', ', ', $normalized);
        $normalized = preg_replace('/,?\s*(?:hoặc|và)\s+/iu', ', ', $normalized);

        $rawParts = preg_split('/\s*[,;]\s*/u', $normalized) ?: [];
        $items = [];
        $spices = [];

        foreach ($rawParts as $part) {
            $part = strtr($part, $parenMap);
            $clean = $this->cleanIngredientFragment($part);
            if ($clean === '' || $this->isFillerClause($clean)) {
                continue;
            }

            if (preg_match('/^(?:nhiều|các|vài|một\s+số)?\s*(?:loại\s+)?gia\s*vị(?:\s+(?:đặc\s*trưng|khác))?(?:\s+như)?\s*(.*)$/iu', $clean, $gm)) {
                $after = trim($gm[1]);
                if ($after !== '' && !$this->isFillerClause($after)) {
                    $spices[] = $after;
                } elseif (empty($spices)) {
                    $items[] = 'Gia vị đặc trưng';
                }
                continue;
            }

            $formatted = $this->formatIngredientItem($clean);
            if ($formatted !== '' && !in_array($formatted, $items, true)) {
                $items[] = $formatted;
            }
        }

        if (!empty($spices)) {
            $spiceLabel = count($spices) > 1
                ? implode(', ', $spices) . ' và gia vị'
                : $spices[0] . ' và gia vị';
            $spiceText = $this->formatIngredientItem($spiceLabel);
            // Replace generic "Gia vị đặc trưng" if explicit spices exist
            $items = array_values(array_filter($items, fn ($i) => $i !== 'Gia vị đặc trưng'));
            if ($spiceText !== '' && !in_array($spiceText, $items, true)) {
                $items[] = $spiceText;
            }
        }

        if (empty($items)) {
            return [[$primary], $trailingFlavor];
        }

        return [$items, $trailingFlavor];
    }

    private function cleanIngredientFragment(string $fragment): string
    {
        $fragment = trim($fragment, " \t\n\r\0\x0B.,;:");
        if ($fragment === '') {
            return '';
        }

        $fragment = preg_replace('/^(?:như|là|với|thêm|cùng|sau\s+đó|một\s+ít|một\s+chút|các\s+loại(?:\s+(?:rau(?:\s+củ(?:\s+quả)?)?|trái\s+cây|hải\s+sản))?\s+như)\s+/iu', '', $fragment);
        $fragment = preg_replace('/^(?:được\s+)?(?:quét\s+một\s+lớp|phết\s+một\s+lớp|rắc|rửa\s+sạch|xắt\s+mỏng|cắt\s+thành\s+từng\s+tảng|ướp(?:\s+cùng|\s+với)?|nấu(?:\s+chín)?|trộn(?:\s+chung)?(?:\s+với)?|chiên(?:\s+ngập\s+dầu)?)\s+/iu', '', $fragment);
        $fragment = preg_replace('/\s+(?:được\s+(?:chọn\s+lọc|chế\s*biến|trộn\s+chung|phết|cắt|làm\s+từ|ướp|rửa\s+sạch|xào\s+nhanh)|trước\s+khi\s+|lên\s+trên$).*$/iu', '', $fragment);
        $fragment = preg_replace('/\s+(?:tùy\s+thích|khác(?:\s+để)?|để(?:\s+tạo)?|và)$/iu', '', $fragment);

        return trim($fragment, " \t\n\r\0\x0B.,;:");
    }

    private function isFillerClause(string $text): bool
    {
        return (bool) preg_match(
            '/^(?:ướp$|cắt\s+thành|chọn\s+những|cho\s+đến\s+khi|phơi\s+nắng|sấy\s+khô|nhau\s+theo|thường\s+là|thường\s+được|có\s+thể\s+được|có\s+thể\s+làm|được\s+(?:chế\s*biến|rửa\s+sạch|phối\s+trộn|ướp|nướng\s+cho|tráng\s+mỏng|rang\s+đến)|nổi\s+bật\s+với|tất\s+cả\s+được|đảm\s+bảo\s+chất\s+lượng|an\s+toàn\s+cho|có\s+tác\s+dụng|cải\s+thiện|trải\s+qua|giữ\s+lại|sau\s+đó\s+(?:phơi|được\s+quét)|những\s+con\s+có|đặc\s+biệt\s+phù\s+hợp|nhằm\s+|tùy\s+thích|mát$|khác$|lớp\s+da\s+trở\s+nên)/iu',
            $text
        );
    }

    private function formatIngredientItem(string $item): string
    {
        $item = trim($item, " \t\n\r\0\x0B.,;:");
        if ($item === '' || mb_strlen($item) < 2) {
            return '';
        }

        $first = mb_strtoupper(mb_substr($item, 0, 1, 'UTF-8'), 'UTF-8');

        return $first . mb_substr($item, 1, null, 'UTF-8');
    }

    /**
     * @return array<int, string>
     */
    private function splitSentences(string $paragraph): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', trim($paragraph)) ?: [];

        return array_values(array_filter(array_map('trim', $parts)));
    }

    private function cleanFallbackHtml(string $html): string
    {
        return (string) preg_replace('/^\s*<h[1-6][^>]*>\s*Giới\s+thiệu[^<]*<\/h[1-6]>/iu', '', $html, 1);
    }

    private function normalizeText(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $noEmoji = $this->stripEmojis($decoded);

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $noEmoji));
    }

    private function stripEmojis(string $text): string
    {
        return (string) preg_replace(
            '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0E}\x{FE0F}]/u',
            '',
            $text
        );
    }
}

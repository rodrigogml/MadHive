<?php

declare(strict_types=1);

namespace App\Project\Service;

use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\NodeIterator;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;

/**
 * Converte GFM para o leitor. A pasta relativa delimita os destinos locais permitidos.
 * A aplicação resolve as referências pela API autenticada, sem navegação ou carga automática de URLs.
 */
final class ProjectMarkdownRenderer implements NodeRendererInterface
{
    private const ALERTS = [
        'note' => 'Nota', 'tip' => 'Dica', 'important' => 'Importante',
        'warning' => 'Aviso', 'caution' => 'Cuidado',
    ];

    private int $depth;

    private array $slugs = [];

    public function __construct(string $path)
    {
        $this->depth = $path === '' ? 0 : substr_count($path, '/') + 1;
    }

    public function convert(string $text): string
    {
        $this->slugs = [];
        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 32,
            'max_delimiters_per_line' => 1000,
        ]);
        foreach ([Heading::class, Link::class, Image::class, BlockQuote::class] as $type) {
            $converter->getEnvironment()->addRenderer($type, $this, 100);
        }

        return (string) $converter->convert($text);
    }

    /** Delega citações comuns ao CommonMark. URLs inválidas conservam apenas o rótulo visível. */
    public function render(Node $node, ChildNodeRendererInterface $children): HtmlElement|string|null
    {
        if ($node instanceof BlockQuote) {
            return $this->alert($node, $children);
        }
        if ($node instanceof Image) {
            $alt = $this->plainText($node);

            return $this->local($node->getUrl(), true)
                ? new HtmlElement('img', ['data-document-image' => $node->getUrl(), 'alt' => $alt], '', true)
                : Xml::escape($alt);
        }
        $content = $children->renderNodes($node->children());
        if ($node instanceof Heading) {
            $slug = $this->slug($this->plainText($node));

            return new HtmlElement('h'.$node->getLevel(), [
                'data-document-heading' => $slug,
                'data-source-line' => (string) $node->getStartLine(),
                'data-source-end' => (string) $node->getEndLine(),
            ], $content);
        }
        if ($node instanceof Link && $this->local($node->getUrl(), false)) {
            return new HtmlElement('a', ['data-document-link' => $node->getUrl(), 'href' => '#'], $content);
        }

        return $content;
    }

    /** A verificação usa o caminho decodificado. O atributo mantém a URL relativa e seu fragmento. */
    private function local(string $url, bool $image): bool
    {
        [$path, $fragment] = array_pad(explode('#', $url, 2), 2, '');
        if ($fragment !== '' && ($image || preg_match('/\p{Cc}/u', rawurldecode($fragment)) !== 0)) {
            return false;
        }
        if ($path === '') {
            return $fragment !== '';
        }

        $depth = $this->depth;
        foreach (explode('/', $path) as $part) {
            $segment = rawurldecode($part);
            if ($segment === '' || preg_match('~[/:?\\\\\p{Cc}]~u', $segment) !== 0
                || ($segment === '..' && $depth === 0)) {
                return false;
            }
            if ($segment !== '.') {
                $depth += $segment === '..' ? -1 : 1;
            }
        }

        return $segment !== '.' && $segment !== '..';
    }

    private function plainText(Node $node): string
    {
        $text = '';
        foreach (new NodeIterator($node) as $child) {
            if ($child instanceof Text || $child instanceof Code) {
                $text .= $child->getLiteral();
            } elseif ($child instanceof Newline) {
                $text .= ' ';
            }
        }

        return $text;
    }

    /** Preserva acentos e distingue títulos repetidos dentro do mesmo documento. */
    private function slug(string $text): string
    {
        $base = str_replace(' ', '-', preg_replace('/[^\p{L}\p{M}\p{N}\p{Pc} -]/u', '', mb_strtolower(trim($text))));
        $slug = $base;
        while (isset($this->slugs[$slug])) {
            $slug = $base.'-'.++$this->slugs[$base];
        }
        $this->slugs[$slug] = 0;

        return $slug;
    }

    private function alert(BlockQuote $quote, ChildNodeRendererInterface $children): ?HtmlElement
    {
        $paragraph = $quote->firstChild();
        $marker = $paragraph?->firstChild();
        if (! $paragraph instanceof Paragraph || ! $marker instanceof Text
            || ! preg_match('/^\[!(note|tip|important|warning|caution)\]$/iD', trim($marker->getLiteral()), $match)
            || ($marker->next() && ! $marker->next() instanceof Newline)) {
            return null;
        }

        $marker->next()?->detach();
        $marker->detach();
        if (! $paragraph->hasChildren()) {
            $paragraph->detach();
        }
        $type = strtolower($match[1]);
        $title = new HtmlElement('p', ['class' => 'markdown-alert-title'], self::ALERTS[$type]);

        return new HtmlElement('div', ['class' => 'markdown-alert markdown-alert-'.$type],
            $title.$children->renderNodes($quote->children()));
    }
}

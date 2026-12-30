<?php

namespace plugin\toolcms\app\service;

/**
 * Paginator (built-in plugin implementation, replacing jasongrimes/paginator).
 *
 * Keeps the same constructor parameters, common getters and HTML output as the original package,
 * so templates can use {!! $paginator !!} or (string) $paginator directly.
 */
class Paginator
{
    public const NUM_PLACEHOLDER = '(:num)';

    protected int $totalItems;
    protected int $numPages = 0;
    protected int $itemsPerPage;
    protected int $currentPage;
    protected string $urlPattern;
    protected int $maxPagesToShow = 10;
    protected string $previousText = 'Previous';
    protected string $nextText = 'Next';

    public function __construct(int $totalItems, int $itemsPerPage, int $currentPage, string $urlPattern = '')
    {
        $this->totalItems = $totalItems;
        $this->itemsPerPage = $itemsPerPage === 0 ? 0 : (int)$itemsPerPage;
        $this->currentPage = max(1, $currentPage);
        $this->urlPattern = $urlPattern;
        $this->updateNumPages();
    }

    protected function updateNumPages(): void
    {
        $this->numPages = $this->itemsPerPage === 0 ? 0 : (int)ceil($this->totalItems / $this->itemsPerPage);
    }

    public function setMaxPagesToShow(int $maxPagesToShow): void
    {
        if ($maxPagesToShow < 3) {
            throw new \InvalidArgumentException('maxPagesToShow cannot be less than 3.');
        }
        $this->maxPagesToShow = $maxPagesToShow;
    }

    public function getMaxPagesToShow(): int
    {
        return $this->maxPagesToShow;
    }

    public function setCurrentPage(int $currentPage): void
    {
        $this->currentPage = max(1, $currentPage);
    }

    public function getCurrentPage(): int
    {
        return $this->currentPage;
    }

    public function setItemsPerPage(int $itemsPerPage): void
    {
        $this->itemsPerPage = $itemsPerPage;
        $this->updateNumPages();
    }

    public function getItemsPerPage(): int
    {
        return $this->itemsPerPage;
    }

    public function setTotalItems(int $totalItems): void
    {
        $this->totalItems = $totalItems;
        $this->updateNumPages();
    }

    public function getTotalItems(): int
    {
        return $this->totalItems;
    }

    public function getNumPages(): int
    {
        return $this->numPages;
    }

    public function setUrlPattern(string $urlPattern): void
    {
        $this->urlPattern = $urlPattern;
    }

    public function getUrlPattern(): string
    {
        return $this->urlPattern;
    }

    public function getPageUrl(int $pageNum): string
    {
        return str_replace(self::NUM_PLACEHOLDER, (string)$pageNum, $this->urlPattern);
    }

    public function getNextPage(): ?int
    {
        return $this->currentPage < $this->numPages ? $this->currentPage + 1 : null;
    }

    public function getPrevPage(): ?int
    {
        return $this->currentPage > 1 ? $this->currentPage - 1 : null;
    }

    public function getNextUrl(): ?string
    {
        $page = $this->getNextPage();
        return $page === null ? null : $this->getPageUrl($page);
    }

    public function getPrevUrl(): ?string
    {
        $page = $this->getPrevPage();
        return $page === null ? null : $this->getPageUrl($page);
    }

    /**
     * @return array<int, array{num:int|string, url:?string, isCurrent:bool}>
     */
    public function getPages(): array
    {
        $pages = [];
        if ($this->numPages <= 1) {
            return $pages;
        }

        if ($this->numPages <= $this->maxPagesToShow) {
            for ($i = 1; $i <= $this->numPages; $i++) {
                $pages[] = $this->createPage($i, $i === $this->currentPage);
            }
            return $pages;
        }

        $numAdjacents = (int)floor(($this->maxPagesToShow - 3) / 2);
        $slidingStart = $this->currentPage + $numAdjacents > $this->numPages
            ? $this->numPages - $this->maxPagesToShow + 2
            : $this->currentPage - $numAdjacents;
        if ($slidingStart < 2) {
            $slidingStart = 2;
        }

        $slidingEnd = $slidingStart + $this->maxPagesToShow - 3;
        if ($slidingEnd >= $this->numPages) {
            $slidingEnd = $this->numPages - 1;
        }

        $pages[] = $this->createPage(1, $this->currentPage === 1);
        if ($slidingStart > 2) {
            $pages[] = $this->createPageEllipsis();
        }
        for ($i = $slidingStart; $i <= $slidingEnd; $i++) {
            $pages[] = $this->createPage($i, $i === $this->currentPage);
        }
        if ($slidingEnd < $this->numPages - 1) {
            $pages[] = $this->createPageEllipsis();
        }
        $pages[] = $this->createPage($this->numPages, $this->currentPage === $this->numPages);

        return $pages;
    }

    protected function createPage(int $pageNum, bool $isCurrent = false): array
    {
        return [
            'num' => $pageNum,
            'url' => $this->getPageUrl($pageNum),
            'isCurrent' => $isCurrent,
        ];
    }

    protected function createPageEllipsis(): array
    {
        return [
            'num' => '...',
            'url' => null,
            'isCurrent' => false,
        ];
    }

    public function toHtml(): string
    {
        if ($this->numPages <= 1) {
            return '';
        }

        $html = '<ul class="pagination">';
        if ($this->getPrevUrl()) {
            $html .= '<li><a href="' . htmlspecialchars($this->getPrevUrl()) . '">&laquo; ' . $this->previousText . '</a></li>';
        }

        foreach ($this->getPages() as $page) {
            if ($page['url']) {
                $html .= '<li' . ($page['isCurrent'] ? ' class="active"' : '') . '><a href="'
                    . htmlspecialchars($page['url']) . '">' . htmlspecialchars((string)$page['num']) . '</a></li>';
            } else {
                $html .= '<li class="disabled"><span>' . htmlspecialchars((string)$page['num']) . '</span></li>';
            }
        }

        if ($this->getNextUrl()) {
            $html .= '<li><a href="' . htmlspecialchars($this->getNextUrl()) . '">' . $this->nextText . ' &raquo;</a></li>';
        }
        $html .= '</ul>';

        return $html;
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }

    public function getCurrentPageFirstItem(): ?int
    {
        $first = ($this->currentPage - 1) * $this->itemsPerPage + 1;
        return $first > $this->totalItems ? null : $first;
    }

    public function getCurrentPageLastItem(): ?int
    {
        $first = $this->getCurrentPageFirstItem();
        if ($first === null) {
            return null;
        }
        $last = $first + $this->itemsPerPage - 1;
        return $last > $this->totalItems ? $this->totalItems : $last;
    }

    public function setPreviousText(string $text): self
    {
        $this->previousText = $text;
        return $this;
    }

    public function setNextText(string $text): self
    {
        $this->nextText = $text;
        return $this;
    }
}

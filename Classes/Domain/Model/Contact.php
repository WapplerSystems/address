<?php
declare(strict_types=1);

namespace WapplerSystems\Address\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractValueObject;

/**
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

/**
 * Link model
 */
class Contact extends AbstractValueObject
{

    /**
     * @var string
     */
    protected string $type;

    /**
     * @var string
     */
    protected string $content;

    /**
     * @var int
     */
    protected int $sorting;


    /**
     * @return string
     */
    public function __toString(): string
    {
        return $this->content;
    }


    /**
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @param string $type
     */
    public function setType(string $type): void
    {
        $this->type = $type;
    }

    /**
     * @return string
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * @param string $content
     */
    public function setContent(string $content): void
    {
        $this->content = $content;
    }

    /**
     * @return int
     */
    /**
     * Whether the content is an http(s) URL, so templates can render it as a link.
     */
    public function getIsUrl(): bool
    {
        return preg_match('#^https?://#i', trim($this->content ?? '')) === 1;
    }

    public function getSorting(): int
    {
        return $this->sorting;
    }

    /**
     * @param int $sorting
     */
    public function setSorting(int $sorting): void
    {
        $this->sorting = $sorting;
    }


}

<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Traits\DataProvider\Mage\Core\Model\Session;

use Generator;

trait SessionIdFromUrlTrait
{
    public static function provideCanAdoptSessionIdFromUrl(): Generator
    {
        $hostsA = ['a.example' => true];

        yield 'link from a store domain the session is open on to another' => [true, $hostsA, 'a.example', 'b.example'];
        yield 'host names are not case sensitive' => [true, $hostsA, 'A.Example', 'B.EXAMPLE'];
        yield 'no Referer' => [false, $hostsA, '', 'b.example'];
        yield 'session already open on the current host' => [false, ['a.example' => true, 'b.example' => true], 'a.example', 'b.example'];
        yield 'link on the same host' => [false, $hostsA, 'a.example', 'a.example'];
        yield 'id the server never issued' => [false, [], 'a.example', 'b.example'];
        yield 'Referer from a host the session is not open on' => [false, $hostsA, 'c.example', 'b.example'];
        yield 'unknown current host' => [false, $hostsA, 'a.example', ''];
    }

    /**
     * One request: the session it started from the URL SID either continues the session created on 'a.example'
     * or is ignored
     *
     * [expected session, current host, Referer, SID in the URL, session cookie]
     */
    public static function provideStartWithSessionIdFromUrl(): Generator
    {
        yield 'link from a store domain the session is open on to another' => ['url', 'b.example', 'https://a.example/', 'url', null];
        yield 'same, with the cookie the hop set earlier' => ['url', 'b.example', 'https://a.example/', 'url', 'url'];
        yield 'no Referer' => ['new', 'b.example', null, 'url', null];
        yield 'Referer that is not a store domain' => ['new', 'b.example', 'https://attacker.example/', 'url', null];
        yield 'Referer from a store domain the session is not open on' => ['new', 'b.example', 'https://c.example/', 'url', null];
        yield 'session already open on the current host' => ['new', 'a.example', 'https://a.example/', 'url', null];
        yield 'session already open on the current host keeps the browser cookie' => ['cookie', 'a.example', 'https://a.example/', 'url', 'cookie'];
        yield 'id the server never issued' => ['new', 'b.example', 'https://a.example/', 'neverissued0123456789abcdef', null];
        yield 'id the server never issued keeps the browser cookie' => ['cookie', 'b.example', 'https://a.example/', 'neverissued0123456789abcdef', 'cookie'];
    }
}

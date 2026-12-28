<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

/**
 * Knows every email body the sample has ever shipped, so a deploy can tell one of those from a body
 * the shop owner edited.
 */
class ShippedEmailBodies
{
    /**
     * Hashes of every version of content/email/*.html, as stored in the template. Add the new hash
     * whenever one of those files changes, and never remove an old one.
     */
    private const HASHES = [
        // new-order.html
        '84aa5c7032c22eb7b355302fd4e827e3d36e1b848180128bb35e37b3beeea237',
        '7e0096cd4e2770e56340bbc51c08f59fb04d884d342f4ca3d0b2fee50d39e516',
        'e7e2005c0b1ea8741e047d1a96e3493dcb0f66f9ba062126e10fcd865f30766e',
        // invoice.html
        'cb4c56d1787a614366e0193c048ed232ed9c550cf39c5b97c1509e030439fa42',
        '0be57e15b71af5755f88b171129784f76c9393084d1c7ffff6fa1ddefdd1bd1e',
        '02ae1ea9e47f635bbecdb730296dc1e5e8db100329aff926979c32bb80425e9a',
        // shipment.html
        '4f03b7c15dcfd5ba960f543b4dd354f691a2c57d27afd45c8b8de7d92c578221',
        'c054fa59e144d2937ef6f593fc08bd5bd2827b24d7d93de6ea682378f4496ab0',
        'fbb0f3852826f2b5ea19223bf5e5b23626fd8d9d2bffe7b6a19bec6eaa3d2fe8',
        // credit-memo.html
        'c5e8ccae5c45ac8dbb7c955d9c24382d8b7ca4112e6a5ae1712dce6e602783aa',
        '7c1abdf7f0a389fba47b9804fbddf42f534f10b77fe27ed4d554758cb03614bd',
        'd19c45dccbd5c315bb5626fd85a12cbcfcc30d48300a80b5fdaad02f16d5022a',
        // welcome.html
        'e2ac777eb3d1ae50714c00cb7f47ff603ee135cb0d535c6b0becf30c230b2e52',
        'ea2671c34e06cfc5c2c4f2293ea1e5df3d5a2df1682520c82778906515973a5e',
        // password-reset.html
        'f9de81d7c19948368a882ddbb953a95c928032cf767428d1a4ee626adf143188',
    ];

    /**
     * @param string $body the content of one content/email file
     * @return string the template text the sample stores for it
     */
    public function wrap(string $body): string
    {
        return '{{template config_path="design/email/header_template"}}' . $body
            . '{{template config_path="design/email/footer_template"}}';
    }

    /**
     * @param string $text template text
     * @return bool whether the sample shipped this text in any version
     */
    public function has(string $text): bool
    {
        return in_array($this->hash($text), self::HASHES, true);
    }

    /**
     * @param string $one template text
     * @param string $other template text
     * @return bool whether the two differ at most in line endings and surrounding space
     */
    public function same(string $one, string $other): bool
    {
        return $this->hash($one) === $this->hash($other);
    }

    private function hash(string $text): string
    {
        // Saving a template in the admin posts CRLF.
        return hash('sha256', trim(str_replace(["\r\n", "\r"], "\n", $text)));
    }
}

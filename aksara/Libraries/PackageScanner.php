<?php

/**
 * This file is part of Aksara CMS, both framework and publishing
 * platform.
 *
 * @author     Aby Dahana <abydahana@gmail.com>
 * @copyright  (c) Aksara Laboratory <https://aksaracms.com>
 * @license    MIT License
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the LICENSE.txt file.
 *
 * When the signs come, those who don't believe at "that time"
 * will have only two choices, commit suicide or become brutal.
 */

namespace Aksara\Libraries;

use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scan extracted packages (core update, module and theme) for malicious PHP code
 * before they are copied into the application directory.
 */
class PackageScanner
{
    /**
     * Native functions that should never be called from a package.
     */
    private const DANGEROUS_FUNCTIONS = ['passthru', 'shell_exec', 'system', 'proc_open', 'popen'];

    /**
     * Suspicious code structures, matched against the raw file content.
     */
    private const DANGEROUS_PATTERNS = [
        '/\bassert\s*\(\s*(?:base64_decode|\$_|\$http_)/i',
        '/\b(?:base64_decode|gzinflate|gzuncompress|str_rot13)\s*\(\s*\$_(?:POST|GET|REQUEST|COOKIE|SERVER)/i',
        '/\$(?:_POST|_GET|_REQUEST|_COOKIE)\s*\[[^\]]+\]\s*\(\s*\$/i'
    ];

    /**
     * Check whether all PHP files under the given directory are safe to install.
     */
    public function isSafe(string $path): bool
    {
        if (! is_dir($path)) {
            return false;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            if ($file->isFile() && 'php' === strtolower($file->getExtension())) {
                $content = file_get_contents($file->getRealPath());

                if (false === $content || $this->_hasDangerousCall($content)) {
                    return false;
                }

                foreach (self::DANGEROUS_PATTERNS as $pattern) {
                    if (preg_match($pattern, $content)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * Detect real calls to dangerous functions by reading the PHP tokens, so that
     * plain text, comments and methods sharing the same name are not flagged.
     */
    private function _hasDangerousCall(string $content): bool
    {
        // Whitespaces and comments are ignored, they may sit between the name and its parenthesis
        $tokens = array_values(array_filter(
            PhpToken::tokenize($content),
            fn ($token) => ! $token->isIgnorable()
        ));

        foreach ($tokens as $index => $token) {
            if ($token->is(T_EVAL)) {
                return true;
            }

            // PHP code hidden inside a string, usually written into a new file afterwards
            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
                if (str_contains($token->text, '<?') && $this->_hasDangerousCall($token->text)) {
                    return true;
                }

                continue;
            }

            if (! $token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]) || ! isset($tokens[$index + 1]) || '(' !== $tokens[$index + 1]->text) {
                continue;
            }

            // Normalize "\name" and "namespace\name" into "name"
            $name = preg_replace('/^(?:namespace)?\\\\/', '', strtolower($token->text));

            if (! in_array($name, self::DANGEROUS_FUNCTIONS, true)) {
                continue;
            }

            // Method calls, class instances and declarations are not calls to the native function
            if ($index > 0 && $tokens[$index - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])) {
                continue;
            }

            return true;
        }

        return false;
    }
}

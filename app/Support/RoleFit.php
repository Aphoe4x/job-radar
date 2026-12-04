<?php

namespace App\Support;

/**
 * Drops postings that need a stack the applicant does not have.
 *
 * The shortlist is for one person: PHP/Laravel, Node.js, TypeScript/React,
 * WordPress, MySQL/Postgres. A "Rust engineer" or "Go backend" posting is not
 * a maybe — it is a role that cannot be taken without inventing experience.
 *
 * Only hard requirements count. A language named in the title is decisive; in
 * the body it must be phrased as a requirement ("strong experience with Rust",
 * "must know Go", "5+ years of Scala") and not as a nice-to-have ("Rust is a
 * plus") or one option among several ("Java or PHP").
 *
 * Returns [fit, reason] where fit is one of:
 *   ok        nothing in the posting rules the applicant out
 *   mismatch  the role requires a language or specialism outside their stack
 */
final class RoleFit
{
    public const OK = 'ok';
    public const MISMATCH = 'mismatch';

    /** The languages in the applicant's stack, used to read "X or Y" lists. */
    private const KNOWN = '/\b(?:php|javascript|typescript|node(?:\.js)?|react|next\.js|laravel|wordpress)\b/i';

    /** Language names as written in a posting. Capture group 1 is the language. */
    private const LANG = '(rust|golang|go(?![\s-]*to[\s-]*market)|scala|kotlin|java|ruby|c\+\+|c\s?#|\.net|elixir|erlang|haskell|clojure|swift|solidity|perl|cuda|deno)';

    /** Labels for the metric tooltip / shortlist.md. */
    private const LABELS = [
        'rust' => 'Rust',
        'golang' => 'Go',
        'scala' => 'Scala',
        'kotlin' => 'Kotlin',
        'java' => 'Java',
        'ruby' => 'Ruby',
        'rails' => 'Ruby on Rails',
        'objective-c' => 'Objective-C',
        'c++' => 'C++',
        'c#' => 'C#',
        '.net' => '.NET',
        'elixir' => 'Elixir',
        'erlang' => 'Erlang',
        'haskell' => 'Haskell',
        'clojure' => 'Clojure',
        'swift' => 'Swift',
        'solidity' => 'Solidity',
        'perl' => 'Perl',
        'cuda' => 'CUDA',
        'deno' => 'Deno',
    ];

    /** A language in the title, e.g. "Rust Engineer" or "Backend (Go)". */
    private const RE_TITLE_STACK = '/\b(?:rust|golang|scala|kotlin|java|ruby|rails|elixir|erlang|haskell|clojure|swift|objective-?c|solidity|perl|deno)\b|\bgo\b(?![\s-]*to[\s-]*market)|c\+\+|c\s?#|\.net\b/i';

    /** Compilers, runtimes, kernels: adjacent work, but not this applicant's. */
    private const RE_TITLE_RUNTIME = '/\b(?:compiler|interpreter|runtime|virtual machine|v8|jvm|llvm|wasm|webassembly|kernel|firmware|embedded)\b/i';

    /**
     * Requirement phrasing, in rough order of confidence. Group 1 must be the
     * language so the reason can say "needs Rust" instead of quoting the post.
     */
    private const RE_BODY = [
        '/\b(?:strong|solid|deep|extensive|production|professional|hands-?on|commercial|demonstrable|significant|proven|practical)\s+(?:experience|knowledge|proficiency|expertise|background|skills?|understanding|fluency|command)\s+(?:in|with|of)\s+(?:the\s+)?' . self::LANG . '(?!\w)/i',
        '/\b(?:fluen(?:t|cy)|proficien(?:t|cy)|experienced|expertise)\s+(?:in|with)\s+(?:the\s+)?' . self::LANG . '(?!\w)/i',
        '/\b(?:must|required\s+to|need\s+to)\s+(?:have|know|be\s+(?:proficient|fluent|comfortable)\s+(?:in|with))\s+(?:the\s+)?' . self::LANG . '(?!\w)/i',
        '/\b' . self::LANG . '\s+(?:is\s+)?(?:required|a\s+must|essential)\b/i',
        '/\b(?:expert|strong|deep|solid)\s+' . self::LANG . '\s+(?:skills?|experience|knowledge)\b/i',
        '/\b\d+\+?\s*years?\s+(?:of\s+)?(?:(?:professional|production|hands-?on|commercial)\s+)?' . self::LANG . '\s+(?:experience|development)\b/i',
    ];

    /** Runtime / low-level work stated in the body rather than the title. */
    private const RE_BODY_RUNTIME = [
        '/\b(?:compiler|interpreter|runtime)\s+(?:internals|engineering)\b/i',
        '/\b(?:deep|strong|solid|hands-?on)\s+(?:knowledge|understanding|experience)\s+(?:of|with)\s+(?:the\s+)?(?:deno|v8|jvm|firecracker|microvms?)\b/i',
        '/\bexperience\s+(?:building|working\s+on|designing|writing)\s+(?:compilers?|runtimes?|interpreters?)\b/i',
    ];

    private const OPTIONAL = '/\b(?:plus|nice[\s-]to[\s-]have|bonus|preferred|desirable|optional|advantage|not\s+required)\b/i';

    /**
     * @return array{0: string, 1: string} [fit, short human reason]
     */
    public function classify(string $title, string $text): array
    {
        $title = trim($title);

        if (preg_match(self::RE_TITLE_STACK, $title, $m)) {
            return [self::MISMATCH, 'title asks for ' . $this->label($m[0])];
        }

        if (preg_match(self::RE_TITLE_RUNTIME, $title)) {
            return [self::MISMATCH, 'compiler or runtime work'];
        }

        $text = mb_substr($text, 0, 12000);
        if ($text === '') {
            return [self::OK, ''];
        }

        foreach (self::RE_BODY as $re) {
            if (!preg_match($re, $text, $m, PREG_OFFSET_CAPTURE)) continue;
            $raw = (string)$m[1][0];
            $offset = (int)$m[1][1];
            $end = $offset + strlen($raw);
            if ($this->isOptional($text, $offset, $end)) continue;
            if ($this->hasKnownAlternative(substr($text, $end, 80))) continue;

            return [self::MISMATCH, 'needs ' . $this->label($raw)];
        }

        foreach (self::RE_BODY_RUNTIME as $re) {
            if (!preg_match($re, $text, $m, PREG_OFFSET_CAPTURE)) continue;
            $offset = (int)$m[0][1];
            $end = $offset + strlen((string)$m[0][0]);
            if ($this->isOptional($text, $offset, $end)) continue;

            return [self::MISMATCH, 'runtime or compiler work'];
        }

        return [self::OK, ''];
    }

    /** "Rust is a plus" / "Go preferred" is not a blocker. */
    private function isOptional(string $text, int $offset, int $end): bool
    {
        // Look at the sentence around the match, but never more than ~90
        // characters each way. Job descriptions often use "-" bullets with no
        // full stops, so "the sentence" can otherwise run into a later
        // "Nice to Have:" list and hide a real requirement.
        $start = max(0, $offset - 90);
        $stop = min(strlen($text), $end + 90);

        $dotBefore = strrpos(substr($text, 0, $offset), '.');
        if ($dotBefore !== false && $offset - $dotBefore <= 90) $start = $dotBefore + 1;

        $dotAfter = strpos($text, '.', $end);
        if ($dotAfter !== false && $dotAfter - $end <= 90) $stop = $dotAfter;

        $sentence = substr($text, $start, max(0, $stop - $start));

        return (bool)preg_match(self::OPTIONAL, $sentence);
    }

    /** "Java or PHP" is fine; "Java or Go" is not. */
    private function hasKnownAlternative(string $after): bool
    {
        if (!preg_match('/^\s*(?:,|\/|or|and\/or)\s+(.{1,60})/i', $after, $m)) {
            return false;
        }

        return (bool)preg_match(self::KNOWN, $m[1]);
    }

    private function label(string $raw): string
    {
        $key = strtolower(trim($raw));
        $key = str_replace(' ', '', $key);
        if ($key === 'go') $key = 'golang';

        return self::LABELS[$key] ?? ucfirst($key);
    }
}

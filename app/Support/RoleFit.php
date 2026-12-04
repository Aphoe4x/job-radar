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
    private const LANG = '(rust|golang|go(?![\s-]*to[\s-]*market)|scala|kotlin|java|ruby|python|django|flask|fastapi|c\+\+|c\s?#|\.net|elixir|erlang|haskell|clojure|swift|solidity|perl|cuda|deno)';

    /** Labels for the metric tooltip / shortlist.md. */
    private const LABELS = [
        'rust' => 'Rust',
        'golang' => 'Go',
        'scala' => 'Scala',
        'kotlin' => 'Kotlin',
        'java' => 'Java',
        'ruby' => 'Ruby',
        'rails' => 'Ruby on Rails',
        'python' => 'Python',
        'django' => 'Django',
        'flask' => 'Flask',
        'fastapi' => 'FastAPI',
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
    private const RE_TITLE_STACK = '/\b(?:rust|golang|scala|kotlin|java|ruby|rails|python|django|flask|fastapi|elixir|erlang|haskell|clojure|swift|objective-?c|solidity|perl|deno)\b|\bgo\b(?![\s-]*to[\s-]*market)|c\+\+|c\s?#|\.net\b/i';

    /** Compilers, runtimes, kernels: adjacent work, but not this applicant's. */
    private const RE_TITLE_RUNTIME = '/\b(?:compiler|interpreter|runtime|virtual machine|v8|jvm|llvm|wasm|webassembly|kernel|firmware|embedded)\b/i';

    /**
     * Adjacent specialisms the applicant does not have. These are decisive in
     * the title: model research, infrastructure operations, and blockchain.
     */
    private const RE_TITLE_SPECIALISM = '/\b(?:machine learning|ml|mlops|deep learning|data scientist|data science|research scientist|applied scientist|neuroscien\w*|bioinformatic\w*|computational (?:biolog|scien|chem|phys)\w*|nlp|computer vision|blockchain|web3|defi|smart contracts?|validator|devops|devsecops|sre|site reliability|infrastructure engineer|cloud engineer|kubernetes|systems engineer|network engineer|security engineer|sustaining engineering)\b/i';

    /**
     * The same specialisms when the body phrases them as a hard requirement.
     * "Understanding of blockchain technology" is a no; "blockchain is a plus"
     * is fine.
     */
    private const RE_BODY_SPECIALISM = [
        '/\b(?:understanding|knowledge|experience|familiarity|proficiency)\s+(?:of|with|in)\s+(?:the\s+)?(?:blockchain|dapps?|decentrali[sz]ed applications?|smart contracts?|web3|defi|solidity)\b/i',
        '/\b(?:blockchain|dapps?|decentrali[sz]ed applications?|smart contracts?|web3|defi|solidity)\s+(?:experience|development|knowledge|understanding)\s+(?:is\s+)?(?:required|essential)\b/i',
    ];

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

    /** The applicant has 3+ years; a posting that demands more is a level mismatch. */
    private const MAX_REQUIRED_YEARS = 3;

    /** Number words, so "minimum of six years" is read like "6 years". */
    private const NUMBER_WORDS = [
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6,
        'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11,
        'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15,
    ];

    /**
     * Experience floors. Each pattern captures the lower bound of the ask, and
     * only counts when the sentence binds it to "experience" — "our company is
     * 10 years old" must not read as a requirement.
     */
    private const RE_YEARS = [
        '/\b(?:minimum(?:\s+of)?|at\s+least|min\.?)\s+(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen)\s*(?:\+|plus)?\s*(?:years?|yrs?)(?:[\'’])?\s*(?:of\s+)?(?:[a-z-]+\s+){0,4}?experience\b/i',
        '/\b(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen)\s*(?:\+|plus)\s*(?:years?|yrs?)(?:[\'’])?\s*(?:of\s+)?(?:[a-z-]+\s+){0,4}?experience\b/i',
        '/\b(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen)\s*(?:-|–|to)\s*\d{1,2}\s*(?:\+|plus)?\s*(?:years?|yrs?)(?:[\'’])?\s*(?:of\s+)?(?:[a-z-]+\s+){0,4}?experience\b/i',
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

        if (preg_match(self::RE_TITLE_SPECIALISM, $title, $m)) {
            return [self::MISMATCH, 'specialism outside the stack (' . strtolower(trim($m[0])) . ')'];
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

        // HN-style postings state the stack as a parenthetical list:
        // "Backend Software Engineer (Python, PostgreSQL/PostGIS, Docker, AWS)".
        // A list that is entirely other people's tools is a wall, not a menu.
        $paren = $this->parentheticalMismatch($text);
        if ($paren !== null) {
            return [self::MISMATCH, 'stack list needs ' . $paren];
        }

        foreach (self::RE_YEARS as $re) {
            if (!preg_match_all($re, $text, $matches, PREG_OFFSET_CAPTURE)) continue;
            foreach ($matches[1] as $i => $cap) {
                $years = $this->yearsValue((string)$cap[0]);
                if ($years === null || $years <= self::MAX_REQUIRED_YEARS) continue;

                $offset = (int)$matches[0][$i][1];
                $end = $offset + strlen((string)$matches[0][$i][0]);
                if ($this->isOptional($text, $offset, $end)) continue;

                return [self::MISMATCH, 'asks for ' . $years . '+ years'];
            }
        }

        foreach (self::RE_BODY_SPECIALISM as $re) {
            if (!preg_match($re, $text, $m, PREG_OFFSET_CAPTURE)) continue;
            $offset = (int)$m[0][1];
            $end = $offset + strlen((string)$m[0][0]);
            if ($this->isOptional($text, $offset, $end)) continue;

            return [self::MISMATCH, 'needs blockchain experience'];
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

        // "6 plus years" is a number, not a "nice to have". Drop that phrase
        // before looking for optional markers.
        $sentence = preg_replace('/\b\d+\s+plus\s+(?:years?|yrs?)\b/i', ' ', $sentence);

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

    /**
     * Reads a parenthetical tech list. A list containing one of the applicant's
     * own tools is treated as options, so only an all-foreign list is a wall.
     */
    private function parentheticalMismatch(string $text): ?string
    {
        if (!preg_match_all('/\(([^()]{4,160})\)/', $text, $lists, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        foreach ($lists[1] as $i => $cap) {
            $list = (string)$cap[0];
            $parts = preg_split('/\s*(?:,|\/|&|\band\b)\s*/i', $list, -1, PREG_SPLIT_NO_EMPTY);
            if (count($parts) < 2) continue;
            if (preg_match(self::KNOWN, $list)) continue;

            $offset = (int)$lists[0][$i][1];
            $end = $offset + strlen((string)$lists[0][$i][0]);
            if ($this->isOptional($text, $offset, $end)) continue;

            foreach ($parts as $part) {
                if (preg_match('/\b' . self::LANG . '(?!\w)/i', $part, $m)) {
                    return $this->label($m[1]);
                }
            }
        }

        return null;
    }

    private function yearsValue(string $raw): ?int
    {
        $raw = strtolower(trim($raw));
        if (isset(self::NUMBER_WORDS[$raw])) return self::NUMBER_WORDS[$raw];
        if (ctype_digit($raw)) return (int)$raw;

        return null;
    }

    private function label(string $raw): string
    {
        $key = strtolower(trim($raw));
        $key = str_replace(' ', '', $key);
        if ($key === 'go') $key = 'golang';

        return self::LABELS[$key] ?? ucfirst($key);
    }
}

<?php

namespace App\Support;

/**
 * Decides whether a posting is realistically open to a Nigeria-based applicant.
 *
 * The public feeds lie in both directions: We Work Remotely stamps many
 * country-locked posts as "Anywhere in the World", while Remotive and Jobicy
 * sometimes leave the region blank. So the location field alone is not enough —
 * we also read the posting body for eligibility statements and country-locked
 * "Headquarters: Remote, United States" style lines.
 *
 * Returns [region, reason] where region is one of:
 *   africa     explicitly open to Africa / Nigeria / EMEA
 *   worldwide  location field says anywhere/worldwide and nothing contradicts it
 *   check      region unclear; the applicant should verify before applying
 *   no         explicitly locked to another country or region
 */
final class RegionClassifier
{
    public const AFRICA = 'africa';
    public const WORLDWIDE = 'worldwide';
    public const CHECK = 'check';
    public const NO = 'no';

    private const RE_AFRICA = '/\b(africa|nigeria|emea|sub[\s-]?saharan)\b/i';

    private const RE_WORLDWIDE = '/world[\s-]?wide|anywhere in the world|anywhere|global(ly)?|all countries|most countries|international|remote\s*\(\s*world/i';

    /** Country or region names that lock a posting when they appear in the location field. */
    private const RE_BLOCKED_LOCATION = '/\b(united states|u\.s\.|usa|us only|usa only|us\b|uk\b|canada|canada only|north america|south america|latam|latin america|americas|europe|european union|eu only|eea|uk only|united kingdom|australia|new zealand|oceania|apac|asia|india|pakistan|bangladesh|sri lanka|nepal|philippines|indonesia|vietnam|thailand|malaysia|china|taiwan|hong kong|japan|south korea|singapore|brazil|mexico|argentina|colombia|chile|peru|ecuador|uruguay|paraguay|bolivia|venezuela|costa rica|panama|guatemala|honduras|el salvador|nicaragua|dominican republic|jamaica|cuba|romania|bulgaria|serbia|croatia|czech|hungary|slovakia|slovenia|estonia|latvia|lithuania|sweden|norway|denmark|finland|iceland|switzerland|austria|belgium|italy|greece|malta|cyprus|luxembourg|kenya|ghana|egypt|morocco|tunisia|algeria|rwanda|uganda|tanzania|ethiopia|germany|france|spain|netherlands|poland|portugal|ireland|israel|turkey|ukraine|russia|belarus|kazakhstan|georgia|armenia|azerbaijan|united arab emirates|saudi arabia|qatar|kuwait|bahrain|oman|jordan|lebanon|iraq|iran|afghanistan|myanmar)\b/i';

    /** "South Africa" is a country, not an Africa-wide posting. */
    private const RE_SOUTH_AFRICA = '/\bsouth\s+africa\b/i';

    /** A country in parentheses in the title, e.g. "Python Developer (Ecuador)". */
    private const RE_TITLE_COUNTRY = '/[\(\[]\s*(?:the\s+)?(?:united states|usa|u\.s\.|us|canada|uk|united kingdom|ecuador|brazil|argentina|colombia|chile|peru|mexico|india|pakistan|bangladesh|sri lanka|philippines|indonesia|vietnam|china|japan|singapore|australia|germany|france|spain|netherlands|poland|portugal|ireland|israel|turkey|egypt|morocco|ukraine|romania|bulgaria|serbia|croatia|czech|hungary|slovakia|slovenia|estonia|latvia|lithuania|sweden|norway|denmark|finland|switzerland|austria|belgium|italy|greece|kenya|ghana)\s*[\)\]]/i';

    /** A US state abbreviation after a comma: "Austin, TX". */
    private const RE_US_STATE = '/,\s*(AL|AK|AZ|AR|CA|CO|CT|DE|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY)\b/';

    /**
     * Explicit "you must be allowed to work here" statements. These beat a
     * vague "Anywhere in the World" region field.
     */
    private const RE_WORK_AUTH = '/(?:(?:must|need to|required to|only|able to|proof of|be able to)\s+)?(?:be\s+)?(?:legally\s+)?(authorized|eligible|permitted|able)\s+to\s+work\s+in\s+the\s+(us|u\.s\.|usa|united states|canada|uk|united kingdom)|(must|need to|required to)\s+(be\s+)?(located|based|residing|live|reside)\s+in\s+the\s+(us|u\.s\.|usa|united states|canada|uk|united kingdom)|us\s+(citizens?|residents?)\s+only|only\s+(accept|consider)\w*\s+(candidates|applicants|applications)\s+(in|from|based\s+in|located\s+in)\s+(the\s+)?(us|u\.s\.|usa|united states|canada)|fully\s+remote\s+(within|in)\s+the\s+(us|u\.s\.|usa|united states)|(us|u\.s\.|usa|united states|canada)[-\s]based\s+(only|candidates|residents|employees)|remote\s*[\(\-–]\s*(us|u\.s\.|usa|united states|canada)\b\s*\)?/i';

    /** "Headquarters: Remote, United States" / "Remote - Mexico" — a country-locked posting. */
    private const RE_HQ_COUNTRY = '/\b(united states|u\.s\.|usa|us[-\s]?remote|canada|mexico|brazil|argentina|colombia|chile|peru|india|pakistan|philippines|indonesia|vietnam|china|japan|singapore|australia|germany|france|spain|netherlands|poland|portugal|ireland|israel|turkey|egypt|morocco|ukraine|uk|united kingdom|new york|nyc|san francisco|chicago|seattle|austin|boston|denver|atlanta|toronto|vancouver|bangalore|bengaluru|hyderabad|pune|mumbai|delhi)\b/i';

    /** A location field that is clearly not remote work. */
    private const RE_ONSITE = '/^\s*(onsite|on-site|in[-\s]?person|hybrid)\b/i';

    private const COUNTRY_LABEL = [
        'us' => 'the United States',
        'u.s.' => 'the United States',
        'usa' => 'the United States',
        'united states' => 'the United States',
        'canada' => 'Canada',
        'uk' => 'the UK',
        'united kingdom' => 'the UK',
        'eu' => 'the EU',
        'eea' => 'the EEA',
        'europe' => 'Europe',
        'ecuador' => 'Ecuador',
        'mexico' => 'Mexico',
        'brazil' => 'Brazil',
        'argentina' => 'Argentina',
        'colombia' => 'Colombia',
        'chile' => 'Chile',
        'peru' => 'Peru',
        'india' => 'India',
        'pakistan' => 'Pakistan',
        'philippines' => 'the Philippines',
        'indonesia' => 'Indonesia',
        'vietnam' => 'Vietnam',
        'china' => 'China',
        'japan' => 'Japan',
        'singapore' => 'Singapore',
        'australia' => 'Australia',
        'germany' => 'Germany',
        'france' => 'France',
        'spain' => 'Spain',
        'netherlands' => 'the Netherlands',
        'poland' => 'Poland',
        'portugal' => 'Portugal',
        'ireland' => 'Ireland',
        'israel' => 'Israel',
        'turkey' => 'Turkey',
        'egypt' => 'Egypt',
        'morocco' => 'Morocco',
        'ukraine' => 'Ukraine',
    ];

    /**
     * @return array{0: string, 1: string} [region, short human reason]
     */
    public function classify(string $location, string $text, string $title = '', string $headquarters = ''): array
    {
        $location = trim($location);
        $headquarters = trim($headquarters);
        $hay = $location . ' ' . $headquarters . ' ' . $text;

        if (preg_match(self::RE_ONSITE, $location)) {
            return [self::NO, 'on-site or hybrid role'];
        }

        if (preg_match(self::RE_WORK_AUTH, $hay, $m)) {
            return [self::NO, 'requires work authorization in ' . $this->countryIn($m[0])];
        }

        if ($headquarters !== '' && preg_match(self::RE_HQ_COUNTRY, $headquarters)) {
            return [self::NO, 'headquarters line says ' . $this->quote($headquarters)];
        }

        if (preg_match(self::RE_TITLE_COUNTRY, $title, $tm)) {
            return [self::NO, 'title says ' . $this->quote($tm[0])];
        }

        if (preg_match(self::RE_SOUTH_AFRICA, $location)) {
            return [self::NO, 'location says ' . $this->quote($location)];
        }

        if (preg_match(self::RE_AFRICA, $location) || preg_match('/\bnigeria\b/i', $hay)) {
            return [self::AFRICA, 'open to Africa / Nigeria'];
        }

        if (preg_match(self::RE_WORLDWIDE, $location)) {
            return [self::WORLDWIDE, 'location says ' . $this->quote($location)];
        }

        if (preg_match(self::RE_BLOCKED_LOCATION, $location, $m)) {
            return [self::NO, 'location says ' . $this->quote($location)];
        }

        if (preg_match(self::RE_US_STATE, $location . ' ' . $title)) {
            return [self::NO, 'US state in the location'];
        }

        return [self::CHECK, $location === '' ? 'no region stated' : 'location says ' . $this->quote($location)];
    }

    private function countryIn(string $phrase): string
    {
        if (preg_match('/\b(united states|u\.s\.|usa|us|canada|uk|united kingdom|eu|eea|europe|mexico|brazil|argentina|colombia|chile|peru|ecuador|india|pakistan|philippines|indonesia|vietnam|china|japan|singapore|australia|germany|france|spain|netherlands|poland|portugal|ireland|israel|turkey|egypt|morocco|ukraine)\b/i', $phrase, $m)) {
            return self::COUNTRY_LABEL[strtolower($m[1])] ?? strtoupper($m[1]);
        }

        return 'another country';
    }

    private function quote(string $value): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);

        return '“' . (mb_strlen($value) > 40 ? mb_substr($value, 0, 37) . '…' : $value) . '”';
    }
}

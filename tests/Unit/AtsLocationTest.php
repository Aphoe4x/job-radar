<?php

namespace Tests\Unit;

use App\Support\AtsLocation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AtsLocationTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function pages(): array
    {
        $jsonLd = <<<'HTML'
            <html><head>
            <script type="application/ld+json">
            {"@context":"https://schema.org","@type":"JobPosting","title":"Developer",
             "jobLocation":{"@type":"Place","address":{"addressLocality":"Portland","addressRegion":"OR","addressCountry":"US"}}}
            </script></head><body></body></html>
            HTML;

        return [
            'schema.org job posting' => [$jsonLd, 'Portland, OR, US'],
            'embedded state location' => [
                '<html><script>window.__JOB__={"location":"Portland, Oregon, United States"};</script></html>',
                'Portland, Oregon, United States',
            ],
            'header line on the page' => [
                '<html><body><h1>WordPress Theme &amp; Plugin Developer</h1><div class="meta">Portland, Oregon, United States</div></body></html>',
                'Portland, Oregon, United States',
            ],
            'location below the navigation' => [
                '<html><body>' . str_repeat('<div>menu</div>', 40) . '<h1>Developer</h1><ul><li>Portland, Oregon, United States</li></ul></body></html>',
                'Portland, Oregon, United States',
            ],
            'country in boilerplate is ignored' => [
                '<html><body><h1>Backend Engineer</h1><p>We are a United States company with an office in Austin, TX. Remote worldwide.</p></body></html>',
                null,
            ],
            'remote global is still a location' => [
                '<html><script>window.__JOB__={"location":"Remote, Global"};</script></html>',
                'Remote, Global',
            ],
            'ashby locationName' => [
                '<html><script>window.__DATA__={"departmentExternalName":"Engineering","locationName":"Remote, United States"};</script></html>',
                'Remote, United States',
            ],
            'larajobs worldwide flag' => [
                '<html><script>window.__JOB__={"remoteWorldwide":true,"locations":[{"label":"Germany","country":"DE"}]};</script></html>',
                'Worldwide',
            ],
            'larajobs nigeria location' => [
                '<html><script>window.__JOB__={"remoteWorldwide":false,"locations":[{"label":"Lagos, Lagos, Nigeria","country":"NG"}]};</script></html>',
                'Lagos, Lagos, Nigeria',
            ],
            'larajobs country list' => [
                '<html><script>window.__JOB__={"remoteWorldwide":false,"locations":[{"label":"Austria","country":"AT"},{"label":"Germany","country":"DE"}]};</script></html>',
                'Austria / Germany',
            ],
            'no location at all' => [
                '<html><body><h1>Backend Engineer</h1><p>Build APIs. Work from anywhere.</p></body></html>',
                null,
            ],
        ];
    }

    #[DataProvider('pages')]
    public function test_it_extracts_a_location(string $html, ?string $expected): void
    {
        $this->assertSame($expected, AtsLocation::extract($html));
    }

    public function test_it_finds_the_ats_link_on_a_posting(): void
    {
        $html = '<a href="/job/apply">Apply</a><a href="https://steward-web-development.careers-page.com/jobs/6a8bcf98">Apply Now</a>';

        $this->assertSame(
            'https://steward-web-development.careers-page.com/jobs/6a8bcf98',
            AtsLocation::findAtsLink($html, 'https://jobs.wordpress.net/job/wordpress-theme-plugin-developer-4/')
        );
    }

    public function test_it_ignores_non_ats_links(): void
    {
        $html = '<a href="https://example.com/careers">Careers</a><a href="https://twitter.com/company">Twitter</a>';

        $this->assertNull(AtsLocation::findAtsLink($html, 'https://example.com/jobs/1'));
    }
}

<?php

namespace Tests\Unit;

use App\Support\RegionClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RegionClassifierTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3?: string}>
     */
    public static function cases(): array
    {
        return [
            'US work authorization beats "anywhere"' => [
                'Anywhere in the World',
                'Must be legally authorized to work in the US.',
                RegionClassifier::NO,
            ],
            'US-only candidates' => [
                'Anywhere in the World',
                'At this time, we are only considering candidates located in and authorized to work in the United States.',
                RegionClassifier::NO,
            ],
            'fully remote within the US' => [
                'Anywhere in the World',
                'Fully remote within the United States. Occasional travel to our New York office.',
                RegionClassifier::NO,
            ],
            'US headquarters line' => [
                'Anywhere in the World',
                'Great role, remote friendly.',
                RegionClassifier::NO,
                'Remote, United States',
            ],
            'US headquarters without a comma' => [
                'Anywhere in the World',
                'Great role, remote friendly.',
                RegionClassifier::NO,
                'Remote United States',
            ],
            'city headquarters line' => [
                'Anywhere in the World',
                'Great role, remote friendly.',
                RegionClassifier::NO,
                'Chicago, US-Remote',
            ],
            'India headquarters line' => [
                'Anywhere in the World',
                'Great role, remote friendly.',
                RegionClassifier::NO,
                'Remote - Bangalore, India',
            ],
            'remote country in the body' => [
                '',
                'Full-Stack Engineer, Part-Time AI Code Evaluation - Remote (United States)',
                RegionClassifier::NO,
            ],
            'north america location' => [
                'North America',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'oceania location' => [
                'Oceania Only',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'US state in the location' => [
                'Austin, TX',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'South Africa is a country, not Africa-wide' => [
                'Remote - South Africa',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'Romania location' => [
                'Remote - Romania',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'Europe-only location' => [
                'Remote - Europe',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'Kenya-only location' => [
                'Remote (Kenya)',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'Ecuador location' => [
                'Ecuador',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'country in the title' => [
                '',
                'Remote role.',
                RegionClassifier::NO,
                '',
                'Python Developer (Ecuador)',
            ],
            'HN remote US location' => [
                'REMOTE US',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'HN UK location' => [
                'REMOTE (UK) considered',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'on-site role' => [
                'ONSITE (hybrid: remote most of the week)',
                'Remote role.',
                RegionClassifier::NO,
            ],
            'EMEA is open to Nigeria' => [
                'EMEA Only',
                'Remote role.',
                RegionClassifier::AFRICA,
            ],
            'explicit Nigeria mention' => [
                'Remote',
                'We hire across Africa, including Nigeria.',
                RegionClassifier::AFRICA,
            ],
            'genuinely worldwide' => [
                'Anywhere in the World',
                'Headquarters: Remote',
                RegionClassifier::WORLDWIDE,
            ],
            'US customers are not a restriction' => [
                'Worldwide',
                'Our customers in the United States rely on us.',
                RegionClassifier::WORLDWIDE,
            ],
            'unknown region needs checking' => [
                '',
                'Build things with us.',
                RegionClassifier::CHECK,
            ],
        ];
    }

    #[DataProvider('cases')]
    public function test_it_classifies_the_region(string $location, string $text, string $expected, string $headquarters = '', string $title = ''): void
    {
        [$region] = (new RegionClassifier())->classify($location, $text, $title, $headquarters);

        $this->assertSame($expected, $region);
    }

    public function test_it_uses_the_headquarters_field_from_the_feed(): void
    {
        [$region, $reason] = (new RegionClassifier())->classify(
            'Anywhere in the World',
            'Great role, remote friendly.',
            '',
            'Remote - India'
        );

        $this->assertSame(RegionClassifier::NO, $region);
        $this->assertStringContainsString('India', $reason);
    }

    public function test_it_explains_why_a_role_is_locked(): void
    {
        [$region, $reason] = (new RegionClassifier())->classify(
            'Anywhere in the World',
            'Must be legally authorized to work in the US.'
        );

        $this->assertSame(RegionClassifier::NO, $region);
        $this->assertStringContainsString('United States', $reason);
    }
}

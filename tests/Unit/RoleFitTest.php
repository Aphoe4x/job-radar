<?php

namespace Tests\Unit;

use App\Support\RoleFit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RoleFitTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function cases(): array
    {
        return [
            'rust in the title' => [
                'Rust Engineer',
                '',
                RoleFit::MISMATCH,
            ],
            'go in the title' => [
                'Backend Engineer (Go)',
                '',
                RoleFit::MISMATCH,
            ],
            'golang in the title' => [
                'Golang Developer',
                '',
                RoleFit::MISMATCH,
            ],
            'java in the title' => [
                'Java Developer, Payments',
                '',
                RoleFit::MISMATCH,
            ],
            'javascript is not java' => [
                'JavaScript Engineer',
                '',
                RoleFit::OK,
            ],
            'c sharp and dotnet' => [
                'C# .NET Developer',
                '',
                RoleFit::MISMATCH,
            ],
            'go to market is not go' => [
                'Go-To-Market Engineer',
                '',
                RoleFit::OK,
            ],
            'php laravel title' => [
                'Senior PHP / Laravel Developer',
                '',
                RoleFit::OK,
            ],
            'wordpress title' => [
                'WordPress Theme Developer',
                '',
                RoleFit::OK,
            ],
            'rust required in the body' => [
                'Software Engineer - Functions',
                'You have strong experience with Rust and a good eye for performance.',
                RoleFit::MISMATCH,
            ],
            'fluency in rust' => [
                'Platform Engineer',
                'At least 5 years of backend or systems experience, with strong fluency in Rust and TypeScript.',
                RoleFit::MISMATCH,
            ],
            'go requirement' => [
                'Backend Engineer',
                'We need someone who has strong experience with Go and distributed systems.',
                RoleFit::MISMATCH,
            ],
            'scala years' => [
                'Data Engineer',
                '5+ years of Scala experience building data pipelines.',
                RoleFit::MISMATCH,
            ],
            'c++ requirement' => [
                'Software Engineer',
                'Must know C++ and low-level memory management.',
                RoleFit::MISMATCH,
            ],
            'c sharp requirement' => [
                'Backend Engineer',
                'Strong C# skills and experience with SQL Server.',
                RoleFit::MISMATCH,
            ],
            'ruby requirement' => [
                'Product Engineer',
                '3+ years of Ruby experience in a production Rails app.',
                RoleFit::MISMATCH,
            ],
            'rust is a plus' => [
                'Backend Engineer',
                'Experience with Rust is a plus, but not required.',
                RoleFit::OK,
            ],
            'go requirement in a long bullet list' => [
                'Deployment Engineer',
                'What You’ll Be Responsible for: build and maintain the operator. You Might Be a Good Fit If You have: Strong systems programming skills - Proficiency in Go and experience building production-grade operators or controllers Deep Kubernetes expertise - Hands-on experience with Kubernetes internals Nice to Have: Terraform, Pulumi, CSI storage drivers',
                RoleFit::MISMATCH,
            ],
            'java or php is fine' => [
                'Backend Engineer',
                'Strong experience in Java or PHP is welcome.',
                RoleFit::OK,
            ],
            'java or go is not fine' => [
                'Backend Engineer',
                'Strong experience in Java or Go is required.',
                RoleFit::MISMATCH,
            ],
            'typescript node stack' => [
                'Full-Stack Engineer',
                'Our stack is TypeScript, Node.js, React and Postgres.',
                RoleFit::OK,
            ],
            'deno runtime internals' => [
                'Platform Engineer',
                'Deep knowledge of the Deno runtime and V8 isolates is essential.',
                RoleFit::MISMATCH,
            ],
            'compiler work' => [
                'Software Engineer, Compiler',
                'Work on the next generation of our toolchain.',
                RoleFit::MISMATCH,
            ],
            'nice to have go' => [
                'Full-Stack Developer',
                'Familiarity with Go is nice to have.',
                RoleFit::OK,
            ],
            'wordpress with php' => [
                'WordPress Developer',
                'Custom themes and plugins in PHP, MySQL and JavaScript.',
                RoleFit::OK,
            ],
        ];
    }

    #[DataProvider('cases')]
    public function test_it_classifies_the_stack(string $title, string $text, string $expected): void
    {
        [$fit] = (new RoleFit())->classify($title, $text);

        $this->assertSame($expected, $fit);
    }
}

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
            'python required in the body' => [
                'Backend Engineer',
                'Strong experience with Python and Django.',
                RoleFit::MISMATCH,
            ],
            'python is a plus' => [
                'Backend Engineer',
                'Strong experience with Python is a plus.',
                RoleFit::OK,
            ],
            'django in the title' => [
                'Django Developer',
                '',
                RoleFit::MISMATCH,
            ],
            'python or php is fine' => [
                'Backend Engineer',
                'Strong experience in Python or PHP is welcome.',
                RoleFit::OK,
            ],
            'machine learning title' => [
                'Machine Learning Engineer',
                '',
                RoleFit::MISMATCH,
            ],
            'ai engineer is still in scope' => [
                'AI Engineer',
                'Build LLM agents in TypeScript and Node.js.',
                RoleFit::OK,
            ],
            'devops title' => [
                'DevOps Engineer (WordPress & Hosting)',
                '',
                RoleFit::MISMATCH,
            ],
            'blockchain requirement in the body' => [
                'Full-Stack Developer',
                'Understanding of blockchain technology and decentralised applications is required.',
                RoleFit::MISMATCH,
            ],
            'blockchain is a plus' => [
                'Full-Stack Developer',
                'Experience with blockchain is a plus.',
                RoleFit::OK,
            ],
            'six years required' => [
                'Software Engineer (PHP)',
                "Minimum of 6 plus years' proven work experience as a PHP software engineer.",
                RoleFit::MISMATCH,
            ],
            'five plus years required' => [
                'Backend Engineer',
                'You have 5+ years of professional experience building APIs.',
                RoleFit::MISMATCH,
            ],
            'range floor of four' => [
                'Backend Engineer',
                '4-6 years of experience with Laravel and MySQL.',
                RoleFit::MISMATCH,
            ],
            'three plus years is within reach' => [
                'Backend Engineer',
                '3+ years of experience with Laravel and MySQL.',
                RoleFit::OK,
            ],
            'range floor of two is within reach' => [
                'Backend Engineer',
                '2-4 years of experience with Laravel and MySQL.',
                RoleFit::OK,
            ],
            'four years is a plus' => [
                'Backend Engineer',
                '4+ years of experience with Go is a plus.',
                RoleFit::OK,
            ],
            'parenthetical stack list' => [
                'Backend Software Engineer',
                'Enveritas | Backend Software Engineer | Remote (Global) | Backend Software Engineer (Python, PostgreSQL/PostGIS, Docker, AWS, Terraform) - $135-$155k (worldwide remote)',
                RoleFit::MISMATCH,
            ],
            'parenthetical list with php option' => [
                'Backend Software Engineer',
                'Our stack (Python, PHP, MySQL) is a guideline, not a gate.',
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

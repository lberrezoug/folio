<?php

namespace App\Support\Data;

/**
 * Blocks of a sample commercial proposal, fully written (no field to complete):
 * a company seminar organised for an SME. Used for the demo data, in the
 * current language.
 */
final class DemoProposal
{
    public static function title(): string
    {
        return __('demo.proposal.title');
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function blocks(): array
    {
        return [
            ['type' => 'cover', 'data' => [
                'style' => 'theme',
                'kicker' => __('demo.proposal.t01'),
                'title' => __('demo.proposal.t02'),
                'client_line' => __('demo.proposal.t03'),
                'reference_line' => __('demo.proposal.t04'),
            ]],
            ['type' => 'text', 'data' => [
                'heading' => __('demo.proposal.t05'),
                'body' => __('demo.proposal.t06')
                    .__('demo.proposal.t07')
                    .__('demo.proposal.t08'),
            ]],
            ['type' => 'key-figures', 'data' => ['items' => [
                ['value' => '80', 'label' => __('demo.proposal.t09')],
                ['value' => __('demo.proposal.t10'), 'label' => __('demo.proposal.t11')],
                ['value' => '1', 'label' => __('demo.proposal.t12')],
            ]]],
            ['type' => 'callout', 'data' => [
                'title' => __('demo.proposal.t13'),
                'body' => __('demo.proposal.t14'),
            ]],
            ['type' => 'phases', 'data' => [
                'heading' => __('demo.proposal.t15'),
                'intro' => __('demo.proposal.t16'),
                'new_page' => true,
                'rows' => [
                    ['name' => __('demo.proposal.t17'), 'content' => __('demo.proposal.t18'), 'deliverable' => __('demo.proposal.t19'), 'duration' => __('demo.proposal.t20')],
                    ['name' => __('demo.proposal.t21'), 'content' => __('demo.proposal.t22'), 'deliverable' => __('demo.proposal.t23'), 'duration' => __('demo.proposal.t24')],
                    ['name' => __('demo.proposal.t25'), 'content' => __('demo.proposal.t26'), 'deliverable' => __('demo.proposal.t27'), 'duration' => __('demo.proposal.t28')],
                    ['name' => __('demo.proposal.t29'), 'content' => __('demo.proposal.t30'), 'deliverable' => __('demo.proposal.t31'), 'duration' => __('demo.proposal.t28')],
                ],
            ]],
            ['type' => 'text', 'data' => [
                'heading' => __('demo.proposal.t32'),
                'body' => __('demo.proposal.t33'),
            ]],
            ['type' => 'text', 'data' => [
                'heading' => __('demo.proposal.t34'),
                'new_page' => true,
                'body' => __('demo.proposal.t35')
                    .__('demo.proposal.t36')
                    .__('demo.proposal.t37'),
            ]],
            ['type' => 'milestones', 'data' => [
                'heading' => __('demo.proposal.t38'),
                'items' => [
                    ['when' => __('demo.proposal.t39'), 'what' => __('demo.proposal.t40')],
                    ['when' => __('demo.proposal.t41'), 'what' => __('demo.proposal.t42')],
                    ['when' => __('demo.proposal.t43'), 'what' => __('demo.proposal.t44')],
                    ['when' => __('demo.proposal.t45'), 'what' => __('demo.proposal.t46')],
                ],
            ]],
            ['type' => 'about', 'data' => [
                'heading' => __('demo.proposal.t47'),
                'body' => __('demo.proposal.t48'),
                'points' => [
                    ['title' => __('demo.proposal.t49'), 'text' => __('demo.proposal.t50')],
                    ['title' => __('demo.proposal.t51'), 'text' => __('demo.proposal.t52')],
                    ['title' => __('demo.proposal.t53'), 'text' => __('demo.proposal.t54')],
                    ['title' => __('demo.proposal.t55'), 'text' => __('demo.proposal.t56')],
                ],
            ]],
            ['type' => 'pricing', 'data' => [
                'heading' => __('demo.proposal.t57'),
                'new_page' => true,
                'intro' => __('demo.proposal.t58'),
                'note' => '',
            ]],
            ['type' => 'milestones', 'data' => [
                'heading' => __('demo.proposal.t59'),
                'items' => [
                    ['when' => '1', 'what' => __('demo.proposal.t60')],
                    ['when' => '2', 'what' => __('demo.proposal.t61')],
                    ['when' => '3', 'what' => __('demo.proposal.t62')],
                ],
            ]],
            ['type' => 'signatures', 'data' => [
                'client_label' => __('demo.proposal.t63'),
                'provider_label' => '',
            ]],
        ];
    }
}

<?php

declare(strict_types=1);

/*
 * This file is part of erdmannfreunde/contao-status-update-bundle.
 *
 * (c) Erdmann & Freunde <https://erdmann-freunde.de>
 *
 * @license LGPL-3.0-or-later
 */

namespace ErdmannFreunde\ContaoStatusUpdateBundle\Mailer;

use Contao\BackendUser;
use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\StringUtil;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends a notification mail when a status update transitions to "completed".
 */
class NotificationMailer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MailerInterface $mailer,
        private readonly InsertTagParser $insertTagParser,
        private readonly Security $security,
        private readonly ContaoFramework $framework,
        private readonly TranslatorInterface $translator,
        private readonly string|null $sender = null,
        private readonly string|null $senderName = null,
    ) {
    }

    public function sendForUpdate(int $updateId): void
    {
        $settings = $this->connection->fetchAssociative(
            'SELECT * FROM tl_status_update_settings WHERE id = 1',
        );

        if (!$settings || empty($settings['enable_notifications'])) {
            return;
        }

        $update = $this->connection->fetchAssociative(
            'SELECT * FROM tl_status_update WHERE id = ?',
            [$updateId],
        );

        if (!$update) {
            return;
        }

        $recipients = $this->collectRecipients($settings);

        if ([] === $recipients) {
            return;
        }

        $this->framework->initialize();

        [$subject, $body] = $this->renderMessage($settings, $update);

        $from = $this->getFromAddress($settings);
        $adminEmail = (string) $this->framework->getAdapter(Config::class)->get('adminEmail');

        $email = (new Email())
            ->from($from)
            ->subject(StringUtil::decodeEntities($subject))
            ->html($body)
            ->text(trim(StringUtil::decodeEntities(strip_tags($body))))
        ;

        foreach ($recipients as $address) {
            $email->addTo($address);
        }

        // Replies still reach the administrator when the mail is sent from a domain
        // address of the website
        if ('' !== $adminEmail && strcasecmp($adminEmail, $from->getAddress())) {
            $email->replyTo($adminEmail);
        }

        $this->mailer->send($email);
    }

    /**
     * Many servers only accept senders of the website's own domain, so the
     * administrator address (often the agency's) is only the last resort.
     *
     * @param array<string, mixed> $settings
     */
    private function getFromAddress(array $settings): Address
    {
        $address = (string) ($settings['notification_sender'] ?? '');

        if ('' !== $address) {
            return new Address($address, (string) ($settings['notification_sender_name'] ?? ''));
        }

        if (null !== $this->sender && '' !== $this->sender) {
            return new Address($this->sender, (string) $this->senderName);
        }

        $address = (string) $this->framework->getAdapter(Config::class)->get('adminEmail');

        return new Address('' !== $address ? $address : 'no-reply@localhost');
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return list<string>
     */
    private function collectRecipients(array $settings): array
    {
        $emails = [];

        $userIds = array_filter(array_map('intval', StringUtil::deserialize($settings['notification_recipients'] ?? null, true)));

        if ([] !== $userIds) {
            $rows = $this->connection->fetchFirstColumn(
                'SELECT email FROM tl_user WHERE id IN (?)',
                [$userIds],
                [ArrayParameterType::INTEGER],
            );

            foreach ($rows as $address) {
                if (\is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL)) {
                    $emails[] = $address;
                }
            }
        }

        $current = $this->security->getUser();
        if ($current instanceof BackendUser && filter_var($current->email, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $current->email;
        }

        return array_values(array_unique($emails));
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $update
     *
     * @return array{0: string, 1: string}
     */
    private function renderMessage(array $settings, array $update): array
    {
        // Parse insert tags on the admin-controlled template FIRST, so that any
        // insert-tag-like content inside the status update (title / description) cannot
        // be smuggled into the parser via token substitution.
        $subjectTemplate = $this->insertTagParser->replaceInline(
            (string) ($settings['notification_subject'] ?? ''),
        );
        $bodyTemplate = $this->insertTagParser->replace(
            (string) ($settings['notification_body'] ?? ''),
        );

        $tokens = [
            '##title##' => (string) ($update['title'] ?? ''),
            '##description##' => (string) ($update['description'] ?? ''),
            '##date##' => date('d.m.Y', (int) ($update['date'] ?? 0)),
        ];

        $subject = strtr($subjectTemplate, $tokens);
        $body = strtr($bodyTemplate, $tokens);

        if ('' === $subject) {
            $subject = $this->translator->trans(
                'tl_status_update_settings.notification_subject_default',
                ['%title%' => $update['title'] ?? ''],
                'contao_tl_status_update_settings',
            );
        }

        return [$subject, $body];
    }
}

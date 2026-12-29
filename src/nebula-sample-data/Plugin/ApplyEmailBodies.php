<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\SampleData\Model\ShippedEmailBodies;
use Nebula\Seed\Model\Generator\EmailTemplateGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\ContentHash;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The engine creates email templates with placeholder text. This writes the real bodies from
 * content/email into the templates it created, and leaves a body the shop owner edited alone.
 */
class ApplyEmailBodies
{
    public function __construct(
        private readonly TemplateFactory $templateFactory,
        private readonly TemplateResource $templateResource,
        private readonly EntityTracker $tracker,
        private readonly ShippedEmailBodies $shipped
    ) {
    }

    /**
     * @param EmailTemplateGenerator $subject
     * @param mixed $result
     * @param RunContext $context
     * @param OutputInterface $output
     * @return mixed
     */
    public function afterGenerate(EmailTemplateGenerator $subject, mixed $result, RunContext $context, OutputInterface $output): mixed
    {
        $profile = $context->profile->getCode();
        if ($profile !== ProfileMaterializer::PROFILE) {
            return $result;
        }

        foreach ((array) ($context->profile->get('extras', [])['email_templates'] ?? []) as $data) {
            $id = $this->tracker->findEntityId($profile, EntityTracker::TYPE_EMAIL_TEMPLATE, (string) $data['label']);
            if ($id === null) {
                continue;
            }

            $text = $this->shipped->wrap((string) $data['body']);
            $template = $this->templateFactory->create();
            $this->templateResource->load($template, $id);
            $current = (string) $template->getTemplateText();
            if (!$template->getId() || $this->shipped->same($current, $text)) {
                continue;
            }
            if (!$this->shipped->has($current) && !$this->isPlaceholder($profile, (string) $data['label'], $template)) {
                $output->writeln(sprintf(
                    '  <comment>Email template %s was edited; its body is left as it is.</comment>',
                    $data['label']
                ));
                continue;
            }
            $template->setTemplateText($text);
            $this->templateResource->save($template);
        }

        return $result;
    }

    /**
     * @param string $profile
     * @param string $label
     * @param Template $template
     * @return bool whether the template still holds what the engine wrote when it created it
     */
    private function isPlaceholder(string $profile, string $label, Template $template): bool
    {
        return $this->tracker->contentHash($profile, EntityTracker::TYPE_EMAIL_TEMPLATE, $label) === ContentHash::of([
            'subject' => (string) $template->getData('template_subject'),
            'text' => (string) $template->getData('template_text'),
        ]);
    }
}

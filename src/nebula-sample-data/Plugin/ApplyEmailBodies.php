<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\TemplateFactory;
use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\Seed\Model\Generator\EmailTemplateGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The engine creates email templates with placeholder text. This writes the real bodies from
 * content/email into the templates it created.
 */
class ApplyEmailBodies
{
    public function __construct(
        private readonly TemplateFactory $templateFactory,
        private readonly TemplateResource $templateResource,
        private readonly EntityTracker $tracker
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

            $text = '{{template config_path="design/email/header_template"}}' . $data['body']
                . '{{template config_path="design/email/footer_template"}}';
            $template = $this->templateFactory->create();
            $this->templateResource->load($template, $id);
            if ($template->getTemplateText() !== $text) {
                $template->setTemplateText($text);
                $this->templateResource->save($template);
            }
        }

        return $result;
    }
}

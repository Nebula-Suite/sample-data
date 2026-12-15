<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\MediaGalleryApi\Api\Data\AssetInterfaceFactory;
use Magento\MediaGalleryApi\Api\GetAssetsByPathsInterface;
use Magento\MediaGalleryApi\Api\SaveAssetsInterface;
use Nebula\SampleData\Model\ContentSource;
use Nebula\SampleData\Model\FileSync;
use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\Seed\Model\Generator\CmsGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Copies the shipped images into the media library folder the CMS content points at and
 * registers each as a media gallery asset. Tracked by path, so the engine teardown removes both.
 */
class SeedMediaLibrary
{
    public function __construct(
        private readonly ContentSource $content,
        private readonly Filesystem $filesystem,
        private readonly AssetInterfaceFactory $assetFactory,
        private readonly SaveAssetsInterface $saveAssets,
        private readonly GetAssetsByPathsInterface $getAssetsByPaths,
        private readonly EntityTracker $tracker
    ) {
    }

    /**
     * @param CmsGenerator $subject
     * @param RunContext $context
     * @param OutputInterface $output
     * @return null
     */
    public function beforeGenerate(CmsGenerator $subject, RunContext $context, OutputInterface $output)
    {
        $profile = $context->profile->getCode();
        if ($profile !== ProfileMaterializer::PROFILE) {
            return null;
        }

        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $created = 0;
        $refreshed = 0;
        foreach ((array) $this->content->json('media/slots.json')['slots'] as $slot) {
            $relative = ContentSource::MEDIA_DIR . '/' . $slot['slot'] . '.webp';
            $source = $this->content->assetsDir() . '/media/' . $slot['slot'] . '.webp';
            if (!is_file($source)) {
                continue;
            }

            $replaced = FileSync::copy($source, $media->getAbsolutePath($relative));
            if ($this->tracker->findEntityId($profile, EntityTracker::TYPE_MEDIA_ASSET, $relative) !== null) {
                $refreshed += $replaced ? 1 : 0;
                continue;
            }

            $this->saveAssets->execute([$this->assetFactory->create([
                'path' => $relative,
                'title' => (string) $slot['slot'],
                'source' => 'Local',
                'contentType' => 'image/webp',
                'width' => (int) $slot['width'],
                'height' => (int) $slot['height'],
                'size' => (int) ($media->stat($relative)['size'] ?? 0),
            ])]);
            $saved = $this->getAssetsByPaths->execute([$relative]);
            $assetId = $saved !== [] ? (int) reset($saved)->getId() : 0;
            $this->tracker->record($context->runId, $profile, EntityTracker::TYPE_MEDIA_ASSET, (string) $assetId, $relative);
            $created++;
        }
        $output->writeln(sprintf('  <info>Sample media library: %d image(s) registered, %d refreshed.</info>', $created, $refreshed));

        return null;
    }
}

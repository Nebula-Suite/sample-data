<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\Seed\Model\Profile\Profile;
use Nebula\Seed\Model\Profile\ProfileLoader;

/**
 * Adds the sections generated from content/ whenever the engine loads the nebula-sample profile.
 */
class MaterializeProfile
{
    public function __construct(private readonly ProfileMaterializer $materializer)
    {
    }

    /**
     * @param ProfileLoader $subject
     * @param Profile $result
     * @param string $code
     * @return Profile
     */
    public function afterLoad(ProfileLoader $subject, Profile $result, string $code): Profile
    {
        return $code === ProfileMaterializer::PROFILE ? $this->materializer->materialize($result) : $result;
    }
}

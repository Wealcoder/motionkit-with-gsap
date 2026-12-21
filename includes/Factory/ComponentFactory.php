<?php

/**
 * MotionKit with GSAP. Copyright (c) 2024-2026 Wealcoder / MotionKit.
 * Licensed under the GNU General Public License v2 or later. See LICENSE.txt.
 */

namespace MotionKitConnector\Factory;

/**
 * Component Factory Class
 *
 * @package MotionKitConnector
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use MotionKitConnector\Frontend\Frontend;
use MotionKitConnector\Common\Assets\AssetLoader;

/**
 * Component Factory Class
 *
 * Factory pattern for creating plugin components.
 */
final class ComponentFactory
{
    /**
     * Create frontend instance
     *
     * @return Frontend Frontend instance
     */
    public static function create_frontend(): Frontend
    {
        return new Frontend();
    }

    /**
     * Create asset loader instance
     *
     * @return AssetLoader Asset loader instance
     */
    public static function create_asset_loader(): AssetLoader
    {
        return new AssetLoader();
    }
}

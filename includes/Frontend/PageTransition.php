<?php

/**
 * MotionKit with GSAP. Copyright (c) 2024-2026 Wealcoder / MotionKit.
 * Licensed under the GNU General Public License v2 or later. See LICENSE.txt.
 */

declare(strict_types=1);

namespace MotionKitConnector\Frontend;

use MotionKitConnector\Auth\LicenseStatus;

defined('ABSPATH') || exit;

/**
 * Page Transition Runtime Generator & Manager
 *
 * Automatically generates, enqueues and runs smooth animated page transitions
 * across WordPress page navigations using GSAP with luxury cinematic easing and zero flicker.
 *
 * @package MotionKitConnector
 */
final class PageTransition
{
  // Page transition is a premium feature, and the editor's lock runs in the editor's browser, where it can be stepped around, so the site decides as well. Every reader asks here — the early cover, the view-transition opt-in and the engine enqueue in Frontend — so they can never disagree about whether a transition runs; a cover painted for an engine that was not enqueued would leave the page covered until the timer net.
  public static function allowed_by_plan(): bool
  {
    return LicenseStatus::allows_premium();
  }

  /**
   * Check if page transition is enabled globally
   */
  public static function is_enabled(): bool
  {
    $global = get_option('motionkit_global_settings');
    if (!is_array($global)) {
      return false;
    }

    $pt = $global['pageTransition'] ?? null;
    if (is_object($pt)) {
      $pt = (array) $pt;
    }

    // Strictly `true`, because pageTransitionEngine/config.js is strict. A looser gate here than in the engine means the cover is painted for a transition that will never run, and there is no timer behind this one to undo it.
    return is_array($pt) && ($pt['enable'] ?? null) === true && self::allowed_by_plan();
  }

  /**
   * Get the active transition configuration
   */
  public static function get_config(): ?array
  {
    $global = get_option('motionkit_global_settings');
    if (!is_array($global)) {
      return null;
    }

    $pt = $global['pageTransition'] ?? null;
    if (is_object($pt)) {
      $pt = (array) $pt;
    }

    // See is_enabled(): the same strict comparison, for the same reason.
    if (!is_array($pt) || ($pt['enable'] ?? null) !== true || !self::allowed_by_plan()) {
      return null;
    }

    return $pt;
  }

  /**
   * Opt this document into cross-document view transitions, and tell the engine it did.
   *
   * The at-rule is printed rather than injected from JS because a browser has to know a document
   * takes part in cross-document transitions while it is still parsing — for the page being left as
   * much as the one arriving. A stylesheet inserted later is not a promise the browser can keep.
   *
   * The flag is the other half of the same statement. Browser support alone is not enough to switch
   * the engine onto the view-transition path: without this at-rule there is no transition to drive,
   * and an engine that had already stood its click handler down would leave the site with no page
   * transition at all. Whoever prints the opt-in prints the flag, so the two cannot disagree.
   *
   * A browser with no support ignores both the at-rule and — because the engine checks
   * document.startViewTransition too — the flag, and runs the classic two-document path instead.
   */
  public static function print_head_view_transition(): void
  {
    if (!self::is_enabled()) {
      return;
    }
    ?>
    <style id="motionkit-pt-view-transition">
      @view-transition {
        navigation: auto;
      }
      /* The browser's default root cross-fade, off. It travels with the at-rule rather than being injected by the engine because it has to hold even when the engine never boots — a missing GSAP or a refused config would otherwise leave the opt-in live with nothing driving it, and every navigation on the site would grow a fade nobody asked for. With it, a bailed engine means no animation at all, which is what a site without this feature already does. The engine adds the rules for its own overlay group on top; see injectViewTransitionCss in pageTransitionEngine/dom.js. */
      ::view-transition-old(root),
      ::view-transition-new(root) {
        animation: none;
        mix-blend-mode: normal;
      }
    </style>
    <script id="motionkit-pt-view-transition-flag">
      window.__MOTIONKIT_PT_VIEW_TRANSITION__ = true;
    </script>
    <?php
  }

  /**
   * Print instant anti-flicker early check in <head>
   */
  public static function print_head_early_cover(): void
  {
    if (!self::is_enabled()) {
      return;
    }

    $cfg = self::get_config();
    $preset_cfg = $cfg['preset'] ?? [];
    // The cover exists only to stop a flash of the uncovered page before the engine boots and arrive() sets the real state, so any full-screen fill will do — but it must be the SELECTED preset's colour. This read was hardcoded to `curtain`, so choosing any other transition painted the early cover in a colour from a preset the visitor never sees.
    // A custom transition has no colour setting — its look comes from the user's own tween vars — so the neutral default is the honest fill here rather than a colour borrowed from a preset the visitor never sees.
    $key = ($cfg['tabs'] ?? null) === 'custom'
      ? ''
      : (is_string($preset_cfg['transitionType'] ?? null) ? $preset_cfg['transitionType'] : '');
    $selected = ($key !== '' && is_array($preset_cfg[$key] ?? null)) ? $preset_cfg[$key] : [];
    $fallback = is_array($preset_cfg['curtain'] ?? null) ? $preset_cfg['curtain'] : [];
    $color = esc_attr($selected['color'] ?? $fallback['color'] ?? '#0a0a0a');
    ?>
    <style id="motionkit-pt-early-style">
      .motionkit-pt-overlay {
        position: fixed;
        inset: 0;
        z-index: 9999999;
        pointer-events: none;
        overflow: hidden;
        visibility: hidden;
        transform: translate3d(0, 0, 0);
        -webkit-transform: translate3d(0, 0, 0);
      }
      .motionkit-pt-overlay.is-active,
      html.motionkit-pt-arriving .motionkit-pt-overlay {
        pointer-events: auto !important;
        visibility: visible !important;
      }
      .motionkit-pt-panel {
        position: absolute;
        inset: 0;
        background: <?php echo $color; ?>;
        will-change: transform;
        transform: translate3d(0, 0, 0);
        -webkit-transform: translate3d(0, 0, 0);
      }
    </style>
    <script id="motionkit-pt-early-script">
      (function () {
        try {
          if (sessionStorage.getItem('motionkit-pt-arriving') !== '1') return;
          var html = document.documentElement;
          html.classList.add('motionkit-pt-arriving');
          // The engine drops this class the moment it owns the overlay, so in the normal case the timer never fires. It exists for the case where the engine never boots at all — a 404 on the bundle, a GSAP CDN that never answers — because the rule above is printed !important, and !important is the one thing a CSS animation cannot outrank, so the pure-CSS failsafe pattern the preloader uses is not available here. That leaves this inline script, which is the only JS guaranteed to have run if the class exists at all. Unnetted, the class pins a full-screen pointer-events:auto overlay over the page and no link or button on it can be clicked again.
          // Firing early is harmless: before the engine boots there is no overlay for the rule to match, and once it boots the overlay's own is-active class carries the cover.
          setTimeout(function () {
            html.classList.remove('motionkit-pt-arriving');
          }, 4000);
        } catch (e) {}
      })();
    </script>
    <?php
  }

}

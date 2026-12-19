// `npm run build` writes this into assets/build/configuration/plugin.php, the copy the PHP reads; commit both after a change, or the release refuses to publish.
export const PLUGIN_CONFIG = Object.freeze({
  // Whether the free MotionKit plugin (the motionkit repo) is live on WordPress.org. true: the connector never downloads it on its own, and the admin banner's button installs it from WordPress.org. false: it installs from its latest GitHub release together with this plugin, and no banner shows.
  is_wordpress_live: false,
});

=== Plugixa Video ===
Contributors: zakaria04, freemius
Tags: video, video player, hls, video library, members
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A video library and one fast player for HLS, MP4, YouTube and Vimeo, open to everyone or to signed-in members.

== Description ==

**Plugixa Video** turns any WordPress site into a video platform, managed from a fast React admin.

[__Documentation__](https://www.plugixa.com/documentation/plugixa-video) | [__Contact__](https://www.plugixa.com/contact) | [__Support Forum__](https://wordpress.org/support/plugin/plugixa-video/)

Publish your first video in **3 simple steps**:

1. Open **Plugixa Video → Videos** and add a video: an HLS stream (.m3u8), an MP4 from your media library, or a YouTube or Vimeo link
2. Choose who may watch it: everyone, or signed-in members only
3. Paste `[plvx_video id="123"]` into any page, or open the video's own page

= Key Features =

* **Blocks and Elementor widgets** - add the player, browse page, member library, channels and playlists from the block editor or Elementor, no shortcodes needed
* **One player for every source** - adaptive HLS (with automatic and manual quality selection, and a choice of audio language when the stream has several), MP4, YouTube and Vimeo, all with the same controls
* **A player that feels like an app** - playback speed, keyboard shortcuts, picture-in-picture, full screen, and controls that work on touch screens
* **Resume where you left off** - signed-in viewers continue from their last position, on any device
* **Access you can trust** - the playable URL is only handed out by the server after the access check, never printed into the page, so a cached page cannot leak a members-only video
* **Light on your pages** - the player loads only on pages that show a video, and the HLS engine only for HLS videos
* **Fits any theme** - the player's styles are scoped so they never touch your theme, and the box keeps its size while loading (no layout shift)
* **Privacy-friendly embeds** - YouTube videos use the youtube-nocookie.com domain and Vimeo videos are loaded with Do Not Track
* **Channels and subscriptions** - creators get a channel page; members subscribe in one click and get a feed of new videos
* **Favorites, playlists and history** - members save videos, build playlists they can reorder by drag and drop, and find everything in their library
* **Search and filters** - a browse page with categories, instant search and a filter panel; the admin lists have a filter sidebar too
* **oEmbed** - a video link pasted into another site embeds the player
* **Full width in your theme** - the player and pages use the full width of your theme's container (or its wide or content width, your choice); on block themes, video and channel pages get their own templates, editable in the Site Editor
* **Found in search** - video structured data on each video page and a video sitemap at /video-sitemap.xml; videos need a poster image to be listed
* **Chapters** - write lines such as 00:00 Intro in the description to get timeline marks, a chapter menu and links to each chapter, on HLS and MP4 videos
* **Unlisted videos** - share a video by link only; it stays out of lists, search and sitemaps
* **Password-protected videos** - viewers must enter the password to watch; a video with a password is always unlisted
* **Continue watching and Coming soon** - the library lists what each member started, and scheduled videos show as "Coming soon"
* **Playlist autoplay** - a video opened from a playlist lists the playlist beside it and moves on to the next item
* **Likes and comments** - viewers like videos and comment with WordPress comments
* **Dashboard** - channel views, subscribers and videos at a glance, 30-day trends for views, likes, comments and shares, subscribers gained and lost per day, and views by device. Stored on your own site as daily counts only: the device is kept as one word (mobile, desktop, tablet or TV), read from the browser and then dropped, and no viewer is recorded

= Pro Features =

* **Upload and convert** - drag and drop large files with resumable uploads, bulk upload, and conversion into adaptive HLS (360p, 480p and 720p) on your server with FFmpeg; files browsers can play also work without FFmpeg, with signed links that expire after the viewing
* **Subtitles and transcript** - WebVTT subtitle tracks in any language, uploaded or linked, with the viewer's size and background choice, and a clickable, searchable transcript under the video
* **Analytics without cookies** - views, watch time and top videos per day, stored on your own site. Viewers are told apart by a hash under a secret replaced daily, and those hashes are deleted after a day
* **Related video suggestions** - ranked by series, tags, categories and channel, with hand-pinned picks first and autoplay of the next video
* **Movies and series** - movie details, seasons and episodes with progress bars, and "Mark as watched"
* **Creators and moderation** - a Creator role that manages its own videos and channels and nothing else, with an optional review before what creators publish goes live
* **Roles and permissions** - build your own roles: for videos, channels and series choose all, own or none per action (view, add, edit, delete), decide who may publish without review, import, see analytics or change settings, and give a role to people or to a whole WordPress role. Site administrators are never limited
* **Sell your videos** - pay-per-view, rentals and recurring memberships with Stripe and PayPal built in (no WooCommerce needed); refunds and disputes remove access automatically
* **Audience insights** - where viewers leave each video, how often it buffers, revenue per day and a CSV export of your analytics
* **Invoices and creator earnings** - receipts, numbered invoices, an earnings ledger with CSV export, and revenue sharing with creators on the Unlimited plan
* **Higher quality** - convert up to 1080p, or 4K on the Unlimited plan
* **Cloud encoding and delivery** - hand conversion to an external video service instead of your server
* **Import** - bring in videos from YouTube and Vimeo, with automatic sync of channels and playlists
* **AI subtitles** - generate and translate subtitles with your own AI provider key, and correct them in a built-in editor
* **Extra audio tracks** - upload extra audio tracks, so one video plays in several languages
* **New-video notifications** - a badge in the library and daily or weekly email digests
* **Custom fields** on videos, movies, channels and series - each can be made filterable (it appears in the admin filter sidebar) and searchable
* **Player logo** - your logo over the player, in the corner you choose, with an optional link

= Shortcode Usage =

`[plvx_video id="123"]` - the player for video 123.
`[plvx_video id="123" autoplay="true"]` - start playing as soon as it loads (browsers may require the video to be muted).
`[plvx_browse]` - the browse page: search, filters and rows by category.
`[plvx_library]` - the member's library: continue watching, subscriptions feed, favorites, history, playlists.
`[plvx_channels]` - all channels. `[plvx_channel id="12"]` - one channel.
`[plvx_playlist id="56"]` - one playlist.

Video and channel pages show their player or page automatically. Every shortcode takes `width="full|wide|content"` to override the width setting. On block themes, choose the **Video app (full width)** template for pages that hold these shortcodes.

== Installation ==

= MINIMUM REQUIREMENTS =

* WordPress 6.9 or later
* PHP 8.2 or later

= AUTOMATIC INSTALLATION =

1. In your dashboard go to **Plugins → Add New** and search for "Plugixa Video"
2. Click **Install Now**, then **Activate**
3. The setup wizard opens: it creates your pages and helps you add your first video

== Frequently Asked Questions ==

= Q. Where do my videos come from? =

Use a YouTube or Vimeo link, link to an HLS stream (.m3u8) from your CDN or video host, or pick an MP4 file from your WordPress media library. They play as they are. Uploading large files and converting them into adaptive HLS is part of Pro.

= Q. Can visitors download a members-only video by viewing the page source? =

The page never contains the video address. The player asks the server for it, and the server only answers after checking access. A viewer who has access could still save the file while watching, so use a CDN with signed URLs for strong protection. A plain MP4 or HLS URL you entered yourself is as protected as the server hosting it.

= Q. What happens to my videos if I delete the plugin? =

By default nothing: deleting the plugin removes its files and keeps your videos and viewing progress. You can switch on erasing in **Settings**. Files in your media library are never deleted.

= Q. Does it need any external service? =

No. Nothing is contacted unless a video uses an external source you chose yourself, an editor fetches a YouTube or Vimeo link's details in the video form, or an administrator opts in to Freemius or enters a license key (see External services).

== External services ==

= YouTube =

When a video's source is a YouTube link, the player embeds it from youtube-nocookie.com, which loads in the visitor's browser only on pages showing that video. When an editor clicks "Fetch details" (or leaves the link field) in the video form, the site's server asks YouTube's oEmbed service (www.youtube.com/oembed) for that video's title and thumbnail, sending the video link, and downloads the thumbnail from i.ytimg.com to use as the poster. Like every request WordPress makes, these carry WordPress's standard User-Agent header, which names the WordPress version and the site's address; nothing else is sent by the plugin's server. [Terms of service](https://www.youtube.com/t/terms), [Privacy policy](https://policies.google.com/privacy).

= Vimeo =

When a video's source is a Vimeo link, the player embeds it from player.vimeo.com with Do Not Track enabled, in the visitor's browser only on pages showing that video. When an editor fetches a Vimeo link's details in the video form, the site's server asks Vimeo's oEmbed service (vimeo.com/api/oembed.json) for its title, description, length and thumbnail, sending the video link, and downloads the thumbnail from i.vimeocdn.com. These requests carry WordPress's standard User-Agent header, which names the WordPress version and the site's address. [Terms of service](https://vimeo.com/terms), [Privacy policy](https://vimeo.com/privacy).

= Freemius =

The plugin uses the Freemius SDK, provided by Freemius, Inc., for licensing, software updates and, only if you opt in, usage diagnostics. Nothing is sent to Freemius until an administrator opts in on the screen shown after activation, or enters a license key; if the screen is skipped, nothing is sent. At that moment the SDK sends api.freemius.com the site URL, WordPress and PHP versions, the plugin's version, the active theme and plugins, the site language and the administrator's email address. From then on it also reports the plugin's activation, deactivation and updates and any license change. To stop it, click Opt Out under the plugin's name on the Plugins screen, or deactivate the plugin. The plugin shows no pricing or checkout page inside wp-admin and loads no analytics: its upgrade links are plain links to our plans page on plugixa.com. [Terms of service](https://freemius.com/terms/), [Privacy policy](https://freemius.com/privacy/).

== Screenshots ==

1. Your home page: a poster hero, a featured rail and Continue watching, all made from blocks.
2. The watch page: one player for HLS, MP4, YouTube and Vimeo, with Up next and autoplay.
3. Browse: Continue watching, latest videos and rows by category, with search and filters.
4. Channels that viewers can subscribe to, each with its own page and videos.
5. The Videos list in the admin: source, access, status, views and a shortcode for each video.
6. The video form: a YouTube, Vimeo or file link, access, password, release date and categories.
7. Appearance: pick a site style and preview your home page on a computer or a phone.

== Changelog ==

= 1.1.1 =
* Password-protected videos are now part of the free plugin.
* Selling videos is now entirely part of Pro.
* Block, shortcode and video page output is escaped where it is returned.
* The readme says in one place when Freemius is contacted.

= 1.1.0 =
* New in Pro: Roles and permissions.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.1 =
Password-protected videos are now part of the free plugin.

= 1.0.0 =
First release.

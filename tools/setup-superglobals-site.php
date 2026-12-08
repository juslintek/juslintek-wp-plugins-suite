<?php
/**
 * Builds the unified superglobalsdevelopment.com site: agency homepage at "/",
 * Juslintek plugin showcase under "/wordpress-plugins/", privacy page, menus,
 * header/footer overrides, site icon, default OG image and SEO settings.
 *
 * Run inside the WordPress container, idempotent (safe to re-run):
 *
 *   wp eval-file setup-superglobals-site.php \
 *       target-url=https://superglobalsdevelopment.com \
 *       assets-dir=/tmp/sg-assets [dry-run] [set-siteurl]
 *
 * Options are bare positional words because wp eval-file rejects unknown --flags
 * (env SG_TARGET_URL / SG_ASSETS_DIR / SG_DRY_RUN / SG_SET_SITEURL also work):
 *   --target-url   Public base URL. Old hosts (localhost:8088, gratis.superglobalsdevelopment.com)
 *                  found in content are rewritten to it. Default: current home option.
 *   --assets-dir   Directory with favicon.png and og-superglobals.png (docker cp site/assets there).
 *   --dry-run      Log every write, change nothing.
 *   --set-siteurl  Also update home/siteurl options to the target URL (leave off while WP_HOME is
 *                  pinned in wp-config.php).
 */

if (!defined('ABSPATH')) {
	exit("Run with wp eval-file.\n");
}

// ---------------------------------------------------------------- config ---

function sg_flag(string $name, string $env, $default = '') {
	foreach (($_SERVER['argv'] ?? []) as $a) {
		if ($a === $name) {
			return true;
		}
		if (strpos($a, "$name=") === 0) {
			return substr($a, strlen($name) + 1);
		}
	}
	$e = getenv($env);
	return false !== $e && '' !== $e ? $e : $default;
}

$GLOBALS['SG'] = [
	'target'  => rtrim((string) sg_flag('target-url', 'SG_TARGET_URL', get_option('home')), '/'),
	'assets'  => rtrim((string) sg_flag('assets-dir', 'SG_ASSETS_DIR', '/tmp/sg-assets'), '/'),
	'dry'     => (bool) sg_flag('dry-run', 'SG_DRY_RUN', false),
	'siteurl' => (bool) sg_flag('set-siteurl', 'SG_SET_SITEURL', false),
	'email'   => 'info@superglobalsdevelopment.com',
	'phone'   => '+370 608 91909',
	'hub'     => 'wordpress-plugins',
	'old'     => ['http://localhost:8088', 'https://gratis.superglobalsdevelopment.com'],
	'zips'    => [],
];

// ZIPs served from uploads/juslintek-downloads (docker cp site/downloads/. there): slug => file name.
$GLOBALS['SG']['dldir'] = rtrim((string) sg_flag('downloads-dir', 'SG_DOWNLOADS_DIR', WP_CONTENT_DIR . '/uploads/juslintek-downloads'), '/');
foreach ((array) glob($GLOBALS['SG']['dldir'] . '/juslintek-*.zip') as $z) {
	if (preg_match('/^juslintek-([a-z0-9-]+?)-\d+\.\d+\.\d+\.zip$/', basename($z), $m)) {
		$GLOBALS['SG']['zips'][$m[1]] = basename($z);
	}
}

// wp eval-file runs this file inside a function, so share config through $GLOBALS.
$SG = &$GLOBALS['SG'];

function sg_log(string $m): void {
	global $SG;
	echo ($SG['dry'] ? '[dry] ' : '') . $m . "\n";
}

function sg_opt(string $k, $v): void {
	$cur = get_option($k);
	if (is_scalar($v) && is_scalar($cur) ? (string) $cur === (string) $v : $cur === $v) {
		return;
	}
	sg_log("option $k");
	if (!$GLOBALS['SG']['dry']) {
		update_option($k, $v);
	}
}

/** Insert or update a post only when something differs. Returns the ID (0 in dry-run create). */
function sg_save(array $data): int {
	$id = (int) ($data['ID'] ?? 0);
	if ($id) {
		$cur  = get_post($id);
		$diff = false;
		foreach ($data as $k => $v) {
			if ('ID' !== $k && isset($cur->$k) && (string) $cur->$k !== (string) $v) {
				$diff = true;
			}
		}
		if (!$diff) {
			return $id;
		}
		sg_log("update #$id " . ($data['post_name'] ?? $cur->post_name));
		if ($GLOBALS['SG']['dry']) {
			return $id;
		}
		$r = wp_update_post(wp_slash($data), true);
	} else {
		sg_log('create ' . $data['post_type'] . ' ' . ($data['post_name'] ?? $data['post_title']));
		if ($GLOBALS['SG']['dry']) {
			return 0;
		}
		$r = wp_insert_post(wp_slash($data), true);
	}
	if (is_wp_error($r)) {
		WP_CLI::error($r->get_error_message());
	}
	return (int) $r;
}

function sg_meta(int $id, string $k, $v): void {
	if ($id && !$GLOBALS['SG']['dry'] && get_post_meta($id, $k, true) !== $v) {
		update_post_meta($id, $k, $v);
	}
}

function sg_find_by_meta(string $type, string $key, string $val): int {
	$p = get_posts(['post_type' => $type, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids',
		'meta_key' => $key, 'meta_value' => $val]);
	return $p ? (int) $p[0] : 0;
}

// -------------------------------------------------------- block builders ---

function sg_j(array $a): string {
	return $a ? ' ' . wp_json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
}

function sg_h(int $lvl, string $t, string $color = 'contrast', string $size = '3-xl', bool $center = false, string $weight = '800'): string {
	$a = ['level' => $lvl, 'textColor' => $color, 'fontSize' => $size, 'style' => ['typography' => ['fontWeight' => $weight]]];
	if ($center) {
		$a = ['textAlign' => 'center'] + $a;
	}
	$cls = 'wp-block-heading' . ($center ? ' has-text-align-center' : '') . " has-$color-color has-text-color has-$size-font-size";
	return "<!-- wp:heading" . sg_j($a) . " -->\n<h$lvl class=\"$cls\" style=\"font-weight:$weight\">" . esc_html($t) . "</h$lvl>\n<!-- /wp:heading -->\n";
}

function sg_p(string $t, string $color = 'contrast-2', string $size = 'md', bool $center = false, bool $raw = false): string {
	$a = ['textColor' => $color, 'fontSize' => $size];
	if ($center) {
		$a = ['align' => 'center'] + $a;
	}
	$cls = ($center ? 'has-text-align-center ' : '') . "has-$color-color has-text-color has-$size-font-size";
	return "<!-- wp:paragraph" . sg_j($a) . " -->\n<p class=\"$cls\">" . ($raw ? $t : esc_html($t)) . "</p>\n<!-- /wp:paragraph -->\n";
}

function sg_eyebrow(string $t, bool $center = true): string {
	$a = ['textColor' => 'primary', 'fontSize' => 'xs', 'style' => ['typography' => ['fontWeight' => '700', 'textTransform' => 'uppercase', 'letterSpacing' => '0.15em']]];
	if ($center) {
		$a = ['align' => 'center'] + $a;
	}
	return "<!-- wp:paragraph" . sg_j($a) . " -->\n<p class=\"" . ($center ? 'has-text-align-center ' : '') . "has-primary-color has-text-color has-xs-font-size\" style=\"font-weight:700;letter-spacing:0.15em;text-transform:uppercase\">" . esc_html($t) . "</p>\n<!-- /wp:paragraph -->\n";
}

/** @param array<int,array{0:string,1:string,2?:bool}> $btns [label, href, ghost] */
function sg_buttons(array $btns, bool $center = false): string {
	$o = "<!-- wp:buttons" . sg_j(['layout' => ['type' => 'flex', 'justifyContent' => $center ? 'center' : 'left']]) . " -->\n<div class=\"wp-block-buttons\">\n";
	foreach ($btns as $b) {
		$ghost = !empty($b[2]);
		$o .= '<!-- wp:button' . ($ghost ? sg_j(['className' => 'is-style-ghost']) : '') . " -->\n<div class=\"wp-block-button" . ($ghost ? ' is-style-ghost' : '') . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url($b[1]) . '">' . esc_html($b[0]) . "</a></div>\n<!-- /wp:button -->\n";
	}
	return $o . "</div>\n<!-- /wp:buttons -->\n";
}

function sg_group(string $inner, array $a = [], string $cls = ''): string {
	$classes = 'wp-block-group';
	$style   = '';
	if (!empty($a['backgroundColor'])) {
		$classes .= ' has-' . $a['backgroundColor'] . '-background-color has-background';
	}
	if (!empty($a['anchor'])) {
		$id = ' id="' . esc_attr($a['anchor']) . '"';
	} else {
		$id = '';
	}
	if (isset($a['style']['spacing']['padding']['top'])) {
		$style .= 'padding-top:' . sg_var($a['style']['spacing']['padding']['top']) . ';padding-bottom:' . sg_var($a['style']['spacing']['padding']['bottom']);
	}
	if (!empty($a['align'])) {
		$classes = 'wp-block-group align' . $a['align'] . substr($classes, 14);
	}
	$classes .= $cls ? " $cls" : '';
	return "<!-- wp:group" . sg_j($a) . " -->\n<div$id class=\"$classes\"" . ($style ? " style=\"$style\"" : '') . ">\n$inner</div>\n<!-- /wp:group -->\n";
}

function sg_var(string $v): string {
	return 0 === strpos($v, 'var:preset|') ? 'var(--wp--preset--' . str_replace('|', '--', substr($v, 11)) . ')' : $v;
}

/** Full-width section with vertical padding and constrained inner width. */
function sg_section(string $inner, string $anchor = '', string $bg = 'base-dark', string $content = '1200px'): string {
	$a = ['align' => 'full', 'backgroundColor' => $bg,
		'style' => ['spacing' => ['padding' => ['top' => 'var:preset|spacing|16', 'bottom' => 'var:preset|spacing|16']]],
		'layout' => ['type' => 'constrained', 'contentSize' => $content]];
	if ($anchor) {
		$a = ['anchor' => $anchor] + $a;
	}
	return sg_group($inner, $a);
}

function sg_stat(string $t, string $color, string $size, string $weight): string {
	$a = ['textColor' => $color, 'fontSize' => $size, 'style' => ['typography' => ['fontWeight' => $weight]]];
	return '<!-- wp:paragraph' . sg_j($a) . " -->\n<p class=\"has-$color-color has-text-color has-$size-font-size\" style=\"font-weight:$weight\">" . esc_html($t) . "</p>\n<!-- /wp:paragraph -->\n";
}

function sg_card(string $title, string $text, string $big = '', array $link = []): string {
	$a = ['backgroundColor' => 'surface', 'borderColor' => 'border',
		'style' => ['border' => ['width' => '1px', 'style' => 'solid', 'radius' => '12px'], 'spacing' => ['padding' => ['top' => 'var:preset|spacing|6', 'bottom' => 'var:preset|spacing|6', 'left' => 'var:preset|spacing|6', 'right' => 'var:preset|spacing|6']]],
		'layout' => ['type' => 'default']];
	// Stat cards sit under the page h1 with no h2 in between, so their text is a styled paragraph, not a heading.
	$stat  = $big ? sg_stat($big, 'primary', '4-xl', '800') . sg_stat($title, 'contrast', 'lg', '700') : '';
	$inner = ($big ? $stat : sg_h(3, $title, 'contrast', 'lg', false, '700')) . sg_p($text, 'contrast-2', 'sm') . ($link ? sg_buttons([[$link[0], $link[1], true]]) : '');
	return "<!-- wp:group" . sg_j($a) . " -->\n<div class=\"wp-block-group has-border-color has-border-border-color has-surface-background-color has-background\" style=\"border-style:solid;border-width:1px;border-radius:12px;padding:var(--wp--preset--spacing--6)\">\n$inner</div>\n<!-- /wp:group -->\n";
}

/** @param string[] $cells already-rendered blocks */
function sg_cols(array $cells): string {
	$o = "<!-- wp:columns -->\n<div class=\"wp-block-columns\">\n";
	foreach ($cells as $c) {
		$o .= "<!-- wp:column -->\n<div class=\"wp-block-column\">\n$c</div>\n<!-- /wp:column -->\n";
	}
	return $o . "</div>\n<!-- /wp:columns -->\n";
}

/** Rows of $per cards each. */
function sg_grid(array $cards, int $per = 3): string {
	$o = '';
	foreach (array_chunk($cards, $per) as $row) {
		$o .= sg_cols(array_pad($row, $per, ''));
	}
	return $o;
}

function sg_sec_head(string $eyebrow, string $title, string $intro = ''): string {
	return sg_eyebrow($eyebrow) . sg_h(2, $title, 'contrast', '3-xl', true) . ($intro ? sg_p($intro, 'contrast-2', 'md', true) : '');
}

// ------------------------------------------------------------ page copy ---

function sg_home_content(int $form_id): string {
	global $SG;
	$o = '';

	// Hero
	$hero = sg_eyebrow('Enterprise-Grade Development Solutions')
		. sg_h(1, 'From Complex Backend Systems to AI Integration', 'contrast', '5-xl', true)
		. sg_p('We build scalable, secure, and efficient digital solutions tailored to your business needs, keeping you at the forefront of technology.', 'contrast-2', 'lg', true)
		. sg_buttons([['Start Your Project', '#contact'], ['Explore Services', '#services', true]], true)
		. sg_cols([
			sg_card('SLA Guarantee', 'High-priority resolution for security vulnerabilities', '99.9%'),
			sg_card('Up-to-date', 'Latest frameworks, packages and security standards', '100%'),
			sg_card('Development', 'Flexible team scaling based on project demands', '24/7'),
		]);
	$o .= sg_section($hero, 'top', 'base-dark', '1100px');

	// Services
	$svc = [
		['Complex Backend Development', 'Scalable, high-performance backends optimized for computation-heavy tasks and efficient data processing.'],
		['AI Integration', 'From specialized chatbots to content generators and product management automation using the latest AI technologies.'],
		['Security & Compliance', 'Comprehensive security audits, vulnerability assessments, and implementation of industry-standard security measures.'],
		['Custom Development', 'Bespoke software solutions built from scratch or adapting existing platforms to meet specific business requirements.'],
		['Performance Optimization', 'Enhancing application speed, responsiveness and resource efficiency through expert code optimization.'],
		['Migration & Refactoring', 'Seamlessly transition legacy systems to modern architectures with improved scalability and maintainability.'],
		['SEO Strategy', 'Data-driven SEO implementation with smart content organization and category grouping for maximum visibility.'],
		['Project Management', 'Transparent progress tracking, regular demos, and flexible reporting to keep you aligned with development progress.'],
		['Consulting & Strategy', 'Expert guidance on technology selection, architecture planning, and development roadmaps aligned with business goals.'],
	];
	$cards = array_map(static fn($s) => sg_card($s[0], $s[1]), $svc);
	$o .= sg_section(
		sg_sec_head('Our Expertise', 'Comprehensive Development Solutions', 'From complex backend systems to cutting-edge AI integration, we provide end-to-end development services tailored to your business needs.') . sg_grid($cards),
		'services', 'surface'
	);

	// About
	$bul  = ['Access to specialized talent across various technology stacks', 'Commitment to the latest security standards and best practices', 'Transparent development with continuous client involvement', 'Custom reporting and demo schedules tailored to your needs'];
	$list = "<!-- wp:list {\"className\":\"is-style-no-disc\",\"textColor\":\"contrast-2\"} -->\n<ul class=\"wp-block-list is-style-no-disc has-contrast-2-color has-text-color\">";
	foreach ($bul as $b) {
		$list .= "<!-- wp:list-item -->\n<li>✓ " . esc_html($b) . "</li>\n<!-- /wp:list-item -->";
	}
	$list .= "</ul>\n<!-- /wp:list -->\n";
	$left  = sg_eyebrow('About Superglobals', false) . sg_h(2, 'Led by Industry Experts with a Passion for Excellence', 'contrast', '3-xl')
		. sg_p('Founded by Linas Jusys, Superglobals Development brings together the most qualified managers, CTOs, and developers to deliver exceptional digital solutions. We pride ourselves on our technical expertise, attention to detail, and commitment to your success.')
		. $list . sg_buttons([['Work With Us', '#contact']]);
	$right = sg_grid([sg_card('Senior Developers', '', '10+'), sg_card('Response Time', '', '48h'), sg_card('Project Completion', '', '100%'), sg_card('Happy Clients', '', '20+')], 2);
	$o .= sg_section(sg_cols([$left, $right]), 'about', 'base-dark');

	// Process
	$steps = [
		['01', 'Discovery & Strategy', 'We start by understanding your business goals, technical requirements, and project scope. This phase includes in-depth discussions to align on vision and objectives.'],
		['02', 'Design & Planning', 'Our team designs the architecture, selects appropriate technologies, and creates a detailed project roadmap with milestones, deliverables, and resource allocation.'],
		['03', 'Agile Development', 'Using agile methodologies, we build your solution in iterative cycles. Regular demos allow for feedback and adjustments to keep development aligned with expectations.'],
		['04', 'Testing & Quality Assurance', 'Rigorous testing ensures your solution is robust, secure, and performs optimally. We conduct security audits, performance testing, and functionality verification.'],
		['05', 'Deployment & Integration', 'We carefully deploy your solution to production environments, ensuring smooth integration with existing systems and minimal disruption to operations.'],
		['06', 'Ongoing Support & Optimization', "Our commitment doesn't end at launch. We provide ongoing maintenance, updates, and optimization to ensure your solution continues to deliver value."],
	];
	$cards = array_map(static fn($s) => sg_card($s[1], $s[2], $s[0]), $steps);
	$o .= sg_section(
		sg_sec_head('Our Approach', 'A Development Process Designed for Success', 'Our systematic approach ensures efficient delivery of high-quality solutions that meet your business objectives.') . sg_grid($cards),
		'process', 'surface'
	);

	// Plugins teaser, so the agency homepage points to the showcase
	$o .= sg_section(
		sg_sec_head('Open source', 'Juslintek WordPress plugins', 'A modular suite of WordPress plugins and a block theme we build and maintain. Browse features, live demos and downloads.')
		. sg_buttons([['Explore the plugins', '/wordpress-plugins/'], ['Downloads', '/wordpress-plugins/downloads/', true]], true),
		'plugins', 'base-dark', '900px'
	);

	// Contact
	$info = sg_h(3, 'Contact Information', 'contrast', 'xl', false, '700')
		. sg_p('<strong>Email</strong><br><a href="mailto:' . $SG['email'] . '" style="overflow-wrap:anywhere;font-size:clamp(0.75rem,3.4vw,1rem)">' . $SG['email'] . '</a>', 'contrast-2', 'md', false, true)
		. sg_p('<strong>Phone</strong><br><a href="tel:+37060891909">' . $SG['phone'] . '</a>', 'contrast-2', 'md', false, true)
		. sg_h(4, 'How It Works', 'contrast', 'md', false, '700')
		. sg_p('When you submit this form, your request is stored securely and emailed to our team automatically.', 'contrast-2', 'sm')
		. sg_p('We review every submission in our admin dashboard and reply to you directly by email.', 'contrast-2', 'sm');
	$form = sg_h(3, 'Send Us a Message', 'contrast', 'xl', false, '700')
		. "<!-- wp:shortcode -->\n[juslintek-form id=\"$form_id\" submit_label=\"Send Message\"]\n<!-- /wp:shortcode -->\n";
	$o .= sg_section(
		sg_sec_head('Get In Touch', 'Ready to Start Your Project?', 'Contact us to discuss how we can help bring your vision to life with our expertise in web development and AI solutions.')
		. sg_cols([sg_card_raw($info), sg_card_raw($form)]),
		'contact', 'base-dark', '1100px'
	);
	return $o;
}

function sg_card_raw(string $inner): string {
	$a = ['backgroundColor' => 'surface', 'borderColor' => 'border',
		'style' => ['border' => ['width' => '1px', 'style' => 'solid', 'radius' => '12px'], 'spacing' => ['padding' => ['top' => 'var:preset|spacing|8', 'bottom' => 'var:preset|spacing|8', 'left' => 'var:preset|spacing|8', 'right' => 'var:preset|spacing|8']]],
		'layout' => ['type' => 'default']];
	return "<!-- wp:group" . sg_j($a) . " -->\n<div class=\"wp-block-group has-border-color has-border-border-color has-surface-background-color has-background\" style=\"border-style:solid;border-width:1px;border-radius:12px;padding:var(--wp--preset--spacing--8)\">\n$inner</div>\n<!-- /wp:group -->\n";
}

function sg_hub_content(): string {
	$hero = sg_eyebrow('Juslintek WordPress plugins')
		. sg_h(1, 'A modular plugin suite and block theme for WordPress', 'contrast', '5-xl', true)
		. sg_p('Cache, security, SEO, forms, bookings, courses and more. Every plugin works on its own, and they work together when you install several.', 'contrast-2', 'lg', true)
		. sg_buttons([['Download plugins', '/wordpress-plugins/downloads/'], ['Explore live demos', '/wordpress-plugins/demo/', true], ['Read the docs', '/wordpress-plugins/docs/', true]], true);
	$o = sg_section($hero, 'overview', 'base-dark', '1000px');

	$links = [
		['Features', 'Every plugin and the theme, grouped by what they do.', '/wordpress-plugins/features/'],
		['Downloads', 'ZIP archives for each plugin and the Juslintek theme.', '/wordpress-plugins/downloads/'],
		['Docs', 'Setup guides, WP-CLI commands and hooks.', '/wordpress-plugins/docs/'],
		['Demo', 'Working examples of forms, events, courses, tables and more.', '/wordpress-plugins/demo/'],
		['Reviews', 'Review collection and rating blocks in action.', '/wordpress-plugins/reviews/'],
		['About', 'Who builds Juslintek and how it is maintained.', '/wordpress-plugins/about/'],
	];
	$cards = array_map(static fn($l) => sg_card($l[0], $l[1], '', ['Open ' . $l[0] . ' →', $l[2]]), $links);
	$o .= sg_section(sg_sec_head('Start here', 'Find what you need') . sg_grid($cards), '', 'surface');
	$o .= sg_section(
		sg_h(2, 'Need a custom WordPress build?', 'contrast', '3-xl', true)
		. sg_p('Superglobals Development builds backend systems, integrations and WordPress products.', 'contrast-2', 'md', true)
		. sg_buttons([['Contact us', '/#contact']], true),
		'', 'base-dark', '800px'
	);
	return $o;
}

function sg_privacy_content(): string {
	global $SG;
	$mail = '<a href="mailto:' . $SG['email'] . '">' . $SG['email'] . '</a>';
	$sec  = [
		['Who we are', 'Superglobals Development, founded by Linas Jusys, operates this website. Contact: ' . $mail . ', ' . $SG['phone'] . '.'],
		['What we collect', 'When you use the contact form we store your name, email address, subject, message and the time of submission, so we can answer you. We do not ask for anything else. Privacy-friendly analytics count page views without cookies and without identifying you.'],
		['How we use it', 'We use your message only to reply to your request and to keep a record of the conversation. We do not sell your data and we do not use it for advertising.'],
		['Cookies', 'We use essential cookies only. If we add anything else, the cookie banner will ask you first.'],
		['How long we keep it', 'Contact requests are kept for as long as needed to handle your request and our follow-up, and are deleted on request.'],
		['Your rights', 'You can ask us to export, correct or erase the personal data we hold about you, or object to its processing. Write to ' . $mail . ' and we will respond within 30 days. You can also complain to the State Data Protection Inspectorate (vdai.lrv.lt).'],
	];
	$o = sg_h(1, 'Privacy Policy', 'contrast', '4-xl') . sg_p('Last updated: ' . wp_date('j F Y'), 'contrast-3', 'sm');
	foreach ($sec as $s) {
		$o .= sg_h(2, $s[0], 'contrast', 'xl', false, '700') . sg_p($s[1], 'contrast-2', 'md', false, true);
	}
	return sg_section($o, '', 'base-dark', '760px');
}

// ----------------------------------------------------- content rewriting ---

/** Rewrites URLs and brand copy. Idempotent. */
function sg_rewrite(string $c): string {
	global $SG;
	foreach ($SG['old'] as $old) {
		$c = str_replace($old, $SG['target'], $c);
	}
	$h = $SG['hub'];
	// downloads: any historic location -> /wordpress-plugins/downloads/<file>.zip
	$c = preg_replace('#(?:' . preg_quote($SG['target'], '#') . ')?/wp-content/uploads/gratis-downloads/#', $SG['target'] . "/$h/downloads/", $c);
	$c = preg_replace('#(href=["\'])/downloads/(?=[^"\']+\.zip)#', "$1/$h/downloads/", $c);
	// showcase pages: root-relative -> under the hub (skip already prefixed, anchored on the quote)
	$c = preg_replace('#((?:href|src|action)=["\'])/(features|downloads|demo|reviews|about|docs)(?=[/"\'\#?])#', "$1/$h/$2", $c);
	$c = preg_replace('#((?:href|src|action)=["\'])' . preg_quote($SG['target'], '#') . '/(features|downloads|demo|reviews|about|docs)(?=[/"\'\#?])#', "$1{$SG['target']}/$h/$2", $c);
	// demo theme page: slug is juslintek-theme (formerly gratis-theme / juslintek)
	$c = preg_replace('#/demo/(?:gratis-theme|juslintek)/#', "/demo/juslintek-theme/", $c);
	$c = str_replace("/$h/demo/gratis-theme/", "/$h/demo/juslintek-theme/", $c);
	// install snippets: BASE var pointed at the old uploads dir
	$c = preg_replace('#BASE="[^"]*/wp-content/uploads/(?:gratis|juslintek)-downloads/?"#', 'BASE="' . $SG['target'] . "/$h/downloads\"", $c);
	// download links: point every versioned ZIP name at the file that is actually shipped
	if ($SG['zips']) {
		$pre = '#((?:/' . preg_quote($h, '#') . '/downloads/|\$BASE/))juslintek-';
		$c   = preg_replace_callback($pre . '([a-z0-9-]+?)-(\d+\.\d+\.\d+)\.zip#', static function ($m) use ($SG) {
			return $m[1] . ($SG['zips'][$m[2]] ?? "juslintek-{$m[2]}-{$m[3]}.zip");
		}, $c);
		// the theme install line used the bare theme name
		$c = preg_replace_callback($pre . '(\d+\.\d+\.\d+)\.zip#', static function ($m) use ($SG) {
			return $m[1] . ($SG['zips']['theme'] ?? "juslintek-{$m[2]}.zip");
		}, $c);
	}
	// download cards: version and size label come from the ZIP that the card links to
	if ($SG['zips']) {
		$c = preg_replace_callback('#(<span class="juslintek-catalog-ver">)[^<]*(</span>.*?href="[^"]*?/(juslintek-[a-z0-9-]+?-(\d+\.\d+\.\d+)\.zip)")#s', static function ($m) use ($SG) {
			$f = $SG['dldir'] . '/' . $m[3];
			return is_file($f) ? $m[1] . 'v' . $m[4] . ' · ' . max(1, (int) round(filesize($f) / 1024)) . ' KB' . $m[2] : $m[0];
		}, $c);
	}
	// marketing claims that cannot be backed up, and doc names that changed
	$c = str_replace([
		'a free, open-source WordPress plugin suite that replaces over $3,000/year worth of premium plugins with production-quality, GPL-licensed alternatives',
		'replaces $3,000+/year in premium subscriptions with 33 free, open-source plugins',
		'33 free plugins replacing $3,000+/year in premium subscriptions',
		'Theme + 33 free plugins',
		'<span class="juslintek-bell-icon" aria-hidden="true">🔔</span>',
		'Juslintek Installer',
	], [
		'an open-source WordPress plugin suite of production-quality, GPL-licensed plugins',
		'is made up of 33 open-source plugins',
		'33 open-source plugins in one unified suite',
		'Theme + 33 plugins',
		// inline SVG: the emoji would otherwise be swapped for an external s.w.org image
		'<span class="juslintek-bell-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></span>',
		'Juslintek Suite Hub',
	], $c);
	$c = preg_replace('/\bJuslintek SEO(?!\s+Toolkit)\b/', 'Juslintek SEO Toolkit', $c);
	if (!empty($SG['zips']['theme']) && preg_match('/-(\d+\.\d+\.\d+)\.zip$/', $SG['zips']['theme'], $tm)) {
		$tv = $tm[1];
		$c  = str_replace(
			['(v1.0.2)', 'Block Theme · v1.0.2', 'Download Theme ZIP (v1.0.2)', 'Activate Juslintek Theme (1.0.2)', 'Download the v1.0.2 ', 'version <code>1.0.2</code>', 'juslintek-1.0.2.zip'],
			["(v$tv)", "Block Theme · v$tv", "Download Theme ZIP (v$tv)", "Activate Juslintek Theme ($tv)", "Download the v$tv ", "version <code>$tv</code>", $SG['zips']['theme']],
			$c
		);
	}
	// brand copy (case-sensitive, so lowercase code identifiers stay untouched)
	$c = preg_replace('/\bGRATIS\b/', 'Juslintek', $c);
	$c = preg_replace('/\bGratis Suite\b/', 'Juslintek', $c);
	$c = preg_replace('/\bGratis\b/', 'Juslintek', $c);
	// theme JS API global is JUSLINTEK (notifications.js); the brand rename must not produce Juslintek.toast
	$c = preg_replace('/\b(window\.)?Juslintek(?=\.(?:toast|notify)\b|\s*\|\||\s*&&|\)\s*\{?\s*return)/', '$1JUSLINTEK', $c);
	$c = preg_replace('/\bwindow\.Juslintek\b/', 'window.JUSLINTEK', $c);
	$c = str_replace('/introduction-to-gratis/', '/introduction-to-juslintek/', $c);
	// legacy shortcode aliases -> canonical
	$c = preg_replace('/\[gratis[-_]form\b/', '[juslintek-form', $c);
	return $c;
}

// ---------------------------------------------------------------- run ---

if (!get_option('permalink_structure')) {
	WP_CLI::error('Pretty permalinks are required.');
}
sg_log('target ' . $SG['target']);

// -- 1. assets
$att = [];
foreach (['favicon.png' => 'sg-favicon', 'og-superglobals.png' => 'sg-og'] as $file => $key) {
	$id = sg_find_by_meta('attachment', '_sg_asset', $key);
	if (!$id) {
		$path = $SG['assets'] . '/' . $file;
		if (!is_readable($path)) {
			WP_CLI::error("Missing $path. docker cp site/assets <container>:{$SG['assets']}, or pass --assets-dir.");
		}
		sg_log("import $file");
		if (!$SG['dry']) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$tmp = wp_tempnam($file);
			copy($path, $tmp);
			$id = media_handle_sideload(['name' => $file, 'tmp_name' => $tmp], 0, 'Superglobals Development ' . ('sg-og' === $key ? 'social image' : 'site icon'));
			if (is_wp_error($id)) {
				WP_CLI::error($id->get_error_message());
			}
			update_post_meta($id, '_sg_asset', $key);
		}
	}
	$att[$key] = (int) $id;
}

// -- 2. contact form CPT
$form_id = sg_find_by_meta('jltek_form', '_sg_seed', 'contact');
$form_id = sg_save(['ID' => $form_id, 'post_type' => 'jltek_form', 'post_status' => 'publish', 'post_title' => 'Superglobals Contact']);
if ($form_id || !$SG['dry']) {
	$fields = [
		['id' => 'name', 'type' => 'text', 'label' => 'Name', 'placeholder' => 'Your name', 'required' => true],
		['id' => 'email', 'type' => 'email', 'label' => 'Email', 'placeholder' => 'your.email@example.com', 'required' => true],
		['id' => 'subject', 'type' => 'text', 'label' => 'Subject', 'placeholder' => 'What is your project about?', 'required' => true],
		['id' => 'message', 'type' => 'textarea', 'label' => 'Message', 'placeholder' => 'Describe your project, goals, and any specific requirements...', 'required' => true],
	];
	sg_meta($form_id, '_sg_seed', 'contact');
	sg_meta($form_id, '_juslintek_form_fields', $fields);
	sg_meta($form_id, '_juslintek_form_notify', $SG['email']);
}

// -- 3. hub page. Reuses the old root landing page (slug "home") so its ID survives;
//       the previous content is kept in post meta _sg_prev_content.
$hub = get_page_by_path($SG['hub']);
if (!$hub) {
	$old = get_page_by_path('home');
	if ($old) {
		sg_meta($old->ID, '_sg_prev_content', $old->post_content);
		$hub = $old;
	}
}
$hub_id = sg_save(['ID' => $hub ? $hub->ID : 0, 'post_type' => 'page', 'post_status' => 'publish',
	'post_title' => 'Juslintek WordPress Plugins', 'post_name' => $SG['hub'], 'post_parent' => 0,
	'post_content' => sg_hub_content(), 'page_template' => 'landing']);
if ($hub_id) {
	sg_meta($hub_id, '_wp_page_template', 'landing');
}

// -- 4. reparent showcase pages
foreach (['features', 'downloads', 'demo', 'reviews', 'about'] as $slug) {
	$pg = get_page_by_path($slug);
	if ($pg && $hub_id && (int) $pg->post_parent !== $hub_id) {
		sg_save(['ID' => $pg->ID, 'post_parent' => $hub_id]);
	}
}
// Legacy GitHub repo-filter link on the showcase pages: q=gratis -> q=juslintek.
foreach (['features', 'downloads', 'demo', 'reviews', 'about'] as $slug) {
	$pg = get_page_by_path($SG['hub'] . '/' . $slug) ?: get_page_by_path($slug);
	if ($pg && false !== strpos($pg->post_content, 'q=gratis')) {
		sg_save(['ID' => $pg->ID, 'post_content' => str_replace('q=gratis', 'q=juslintek', $pg->post_content)]);
	}
}
// demo theme page keeps its old-slug redirect via wp_update_post
$dt = get_page_by_path($SG['hub'] . '/demo/gratis-theme') ?: get_page_by_path('demo/gratis-theme');
if ($dt) {
	sg_save(['ID' => $dt->ID, 'post_name' => 'juslintek-theme']);
}
// Legacy page "docs" (/docs/) is superseded by the jltek_doc archive at /wordpress-plugins/docs/;
// draft it so /docs/ can be 301-redirected by the web server (Caddy/nginx).
$docs_page = get_page_by_path('docs');
if ($docs_page && 'draft' !== $docs_page->post_status) {
	sg_save(['ID' => $docs_page->ID, 'post_status' => 'draft']);
}

// Doc entries: theme doc lives at /docs/juslintek-theme/ (was 'juslintek'); two titles got clearer names.
foreach (['juslintek' => 'juslintek-theme'] as $from => $to) {
	$d = get_posts(['post_type' => 'jltek_doc', 'name' => $from, 'numberposts' => 1]);
	if ($d && !get_posts(['post_type' => 'jltek_doc', 'name' => $to, 'numberposts' => 1])) {
		sg_save(['ID' => $d[0]->ID, 'post_name' => $to]);
	}
}
foreach (['juslintek-suite-hub' => ['Juslintek Installer', 'Juslintek Suite Hub'], 'juslintek-seo-toolkit' => ['Juslintek SEO', 'Juslintek SEO Toolkit']] as $slug => $t) {
	$d = get_posts(['post_type' => 'jltek_doc', 'name' => $slug, 'numberposts' => 1]);
	if ($d && $d[0]->post_title === $t[0]) {
		sg_save(['ID' => $d[0]->ID, 'post_title' => $t[1]]);
	}
}
// seeded CRM contact (the only jltek_contact we touch)
$bot = get_posts(['post_type' => 'jltek_contact', 'post_status' => 'any', 'numberposts' => 1, 'title' => 'Gratis Docs Bot']);
if ($bot) {
	sg_save(['ID' => $bot[0]->ID, 'post_title' => 'Juslintek Docs Bot']);
	sg_meta($bot[0]->ID, '_juslintek_crm_name', 'Juslintek Docs Bot');
}
$intro = get_posts(['post_type' => 'jltek_doc', 'name' => 'introduction-to-gratis', 'numberposts' => 1]);
if ($intro) {
	sg_save(['ID' => $intro[0]->ID, 'post_name' => 'introduction-to-juslintek']);
}

// -- 5. brand + link rewrite across content
// demo-data CPTs carry old brand copy too (jltek_contact is skipped on purpose: personal data)
foreach (['page', 'post', 'jltek_doc', 'jltek_popup', 'jltek_testimonial', 'jltek_event', 'jltek_lesson', 'jltek_product', 'jltek_service', 'jltek_project', 'jltek_task', 'jltek_activity', 'jltek_table'] as $type) {
		if (!post_type_exists($type)) {
			continue;
		}
		foreach (get_posts(['post_type' => $type, 'post_status' => 'any', 'numberposts' => -1]) as $p) {
			if ($p->ID === $hub_id) {
				continue; // freshly generated
			}
			$n = ['ID' => $p->ID, 'post_content' => sg_rewrite($p->post_content), 'post_title' => sg_rewrite($p->post_title), 'post_excerpt' => sg_rewrite($p->post_excerpt)];
			sg_save($n);
		}
}

// -- 6. homepage (agency)
$home = get_posts(['post_type' => 'page', 'post_status' => 'any', 'numberposts' => 1, 'meta_key' => '_sg_seed', 'meta_value' => 'agency-home']);
$home_id = sg_save(['ID' => $home ? $home[0]->ID : 0, 'post_type' => 'page', 'post_status' => 'publish',
	'post_title' => 'Superglobals Development', 'post_name' => 'agency-home', 'post_parent' => 0,
	'post_content' => sg_home_content($form_id), 'page_template' => 'landing']);
sg_meta($home_id, '_sg_seed', 'agency-home');
sg_meta($home_id, '_wp_page_template', 'landing');

// -- 7. privacy policy, blog
$priv = get_page_by_path('privacy-policy');
// keep a hand-written policy; replace missing or plain-text generator drafts
$priv_content = $priv && false !== strpos($priv->post_content, '<!-- wp:') ? $priv->post_content : sg_privacy_content();
$priv_id = sg_save(['ID' => $priv ? $priv->ID : 0, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Privacy Policy',
	'post_name' => 'privacy-policy', 'post_content' => $priv_content]);
$blog = get_page_by_path('blog');

if ($home_id) {
	sg_opt('show_on_front', 'page');
	sg_opt('page_on_front', $home_id);
}
if ($blog) {
	sg_opt('page_for_posts', $blog->ID);
}
if ($priv_id) {
	sg_opt('wp_page_for_privacy_policy', $priv_id);
	sg_opt('juslintek_consent_privacy_url', $SG['target'] . '/privacy-policy/');
}

// -- 8. site identity + SEO
sg_opt('blogname', 'Superglobals Development');
sg_opt('blogdescription', 'Web, AI and Backend Engineering');
if ($SG['siteurl']) {
	sg_opt('home', $SG['target']);
	sg_opt('siteurl', $SG['target']);
}
if (!empty($att['sg-favicon'])) {
	sg_opt('site_icon', $att['sg-favicon']);
}
$og = !empty($att['sg-og']) ? wp_get_attachment_url($att['sg-og']) : '';
$ic = !empty($att['sg-favicon']) ? wp_get_attachment_url($att['sg-favicon']) : '';
$seo = (array) get_option('juslintek_seo_settings', []);
$new = array_merge($seo, array_filter([
	'home_title'       => 'Superglobals Development — Web, AI & Backend Engineering',
	'home_description' => 'Superglobals Development builds complex backend systems, AI automation, and full business-logic workflows — plus security audits, refactoring and migration.',
	'org_type'         => 'Organization',
	'org_name'         => 'Superglobals Development',
	'org_logo'         => $ic,
	'default_og_image' => $og,
	'twitter_site'     => '@superglobalsdev',
	'social_profiles'  => "https://github.com/juslintek",
	'enable_schema'    => 1,
	'enable_breadcrumbs' => 1,
	'enable_sitemap'   => 1,
]));
if ($seo != $new) {
	sg_opt('juslintek_seo_settings', $new);
}

// -- 9. navigation + header/footer overrides
function sg_nl(string $label, string $url): string {
	return '<!-- wp:navigation-link ' . wp_json_encode(['label' => $label, 'url' => $url, 'kind' => 'custom', 'isTopLevelLink' => true], JSON_UNESCAPED_SLASHES) . " /-->\n";
}
$h = '/' . $SG['hub'];
$sub = sg_nl('Overview', "$h/") . sg_nl('Features', "$h/features/") . sg_nl('Docs', "$h/docs/") . sg_nl('Downloads', "$h/downloads/")
	. sg_nl('Demo', "$h/demo/") . sg_nl('Reviews', "$h/reviews/") . sg_nl('About', "$h/about/");
$nav = sg_nl('Home', '/') . sg_nl('Services', '/#services') . sg_nl('About', '/#about') . sg_nl('Process', '/#process')
	. '<!-- wp:navigation-submenu ' . wp_json_encode(['label' => 'WordPress Plugins', 'url' => "$h/", 'kind' => 'custom', 'isTopLevelItem' => true], JSON_UNESCAPED_SLASHES) . " -->\n$sub<!-- /wp:navigation-submenu -->\n"
	. sg_nl('Blog', '/blog/') . sg_nl('Contact', '/#contact');
$nav_post = get_posts(['post_type' => 'wp_navigation', 'post_status' => 'any', 'numberposts' => 1, 'meta_key' => '_sg_seed', 'meta_value' => 'header-nav']);
$nav_id = sg_save(['ID' => $nav_post ? $nav_post[0]->ID : 0, 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => 'Header', 'post_name' => 'sg-header', 'post_content' => $nav]);
sg_meta($nav_id, '_sg_seed', 'header-nav');

$theme = get_stylesheet();
function sg_template_part(string $slug, string $area, string $content, string $theme): void {
	$found = get_posts(['post_type' => 'wp_template_part', 'post_status' => 'any', 'name' => $slug, 'numberposts' => 1,
		'tax_query' => [['taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme]]]);
	$id = sg_save(['ID' => $found ? $found[0]->ID : 0, 'post_type' => 'wp_template_part', 'post_status' => 'publish', 'post_title' => ucfirst($slug), 'post_name' => $slug, 'post_content' => $content]);
	if ($id && !$GLOBALS['SG']['dry']) {
		wp_set_object_terms($id, $theme, 'wp_theme');
		wp_set_object_terms($id, $area, 'wp_template_part_area');
	}
}
$hdr = (string) file_get_contents(get_theme_file_path('parts/header.html'));
$ftr = (string) file_get_contents(get_theme_file_path('parts/footer.html'));
if ($hdr && $ftr && $nav_id) {
	$hdr = preg_replace_callback('#<!-- wp:navigation (\{.*?\}) -->.*?<!-- /wp:navigation -->#s', static function ($m) use ($nav_id) {
		return '<!-- wp:navigation ' . wp_json_encode(['ref' => $nav_id] + (array) json_decode($m[1], true), JSON_UNESCAPED_SLASHES) . ' /-->';
	}, $hdr, 1, $cnt);
	$hdr = str_replace(['href="/contact/"', '>Get Started<'], ['href="/#contact"', '>Start Your Project<'], $hdr);
	$map = [
		'A Full Site Editing WordPress block theme built on theme.json v3 with self-hosted typography and 22 block patterns.' => 'Enterprise-grade web development solutions specializing in complex backend systems, AI integration, and scalable digital products.',
		'Built for WordPress · GPL-2.0-or-later' => '<span style="overflow-wrap:anywhere">' . $SG['email'] . '</span>',
		'href="/#features">Features' => 'href="/wordpress-plugins/features/">Plugin Features',
		'href="/#patterns">Patterns' => 'href="/wordpress-plugins/demo/">Plugin Demos',
		'href="/about/">About' => 'href="/#about">About',
		'href="/contact/">Contact' => 'href="/#contact">Contact',
		'>Explore</h2>' => '>Company</h2>',
		'>Theme</h2>' => '>WordPress Plugins</h2>',
		'>Theme Website<' => '>Plugin Overview<',
		'© Juslintek — GPL-2.0-or-later.' => '© 2026 Superglobals Development. All rights reserved. · <a href="/privacy-policy/">Privacy Policy</a>',
		'Powered by WordPress · Full Site Editing' => 'Founded by Linas Jusys',
	];
	foreach ($map as $from => $to) {
		if (false === strpos($ftr . $hdr, $from)) {
			sg_log("warn: footer/header text not found (theme changed?): $from");
		}
	}
	$ftr = str_replace(array_keys($map), array_values($map), $ftr);
	if (empty($cnt)) {
		sg_log('warn: header navigation block not found, header override skipped');
	} else {
		sg_template_part('header', 'header', $hdr, $theme);
	}
	sg_template_part('footer', 'footer', $ftr, $theme);
}

// -- 10. verify forms + cache wiring (read only)
if (function_exists('rest_get_server')) {
	$routes = array_keys(rest_get_server()->get_routes());
	sg_log('forms nonce route: ' . (in_array('/juslintek-forms/v1/nonce', $routes, true) ? 'ok' : 'MISSING'));
	sg_log('cache REST routes: ' . count(array_filter($routes, static fn($r) => 0 === strpos($r, '/juslintek-cache/'))));
}
sg_log('docs rewrite slug option: ' . get_option('juslintek_docs_rewrite_slug', '(unset, plugin default docs)'));
if (!$SG['dry']) {
	flush_rewrite_rules();
	if (function_exists('juslintek_cache_flush_all')) {
		juslintek_cache_flush_all();
	}
}
sg_log("done. hub=#$hub_id home=#$home_id form=#$form_id privacy=#$priv_id nav=#$nav_id");

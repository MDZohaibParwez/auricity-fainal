<?php
// The tools the Claude connector offers. See mcp.php for the protocol side.
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Every editable part of the website, by a friendly name.
//   list    = a list of items (each with an id)
//   doc     = one block of settings/content
//   inbox   = things visitors sent (leads, bookings …): read, update, delete
//   accounts= broker / affiliate / website-user profiles (no passwords here)
// ---------------------------------------------------------------------------
function mcp_sections(): array {
  return [
    'properties' => ['auricity_properties', 'list', 'Property listings (sale, rent, PG, commercial, plots). Prefer the property tools.', 'prop'],
    'projects' => ['auricity_projects', 'list', 'Builder projects. Prefer the project tools.', 'proj'],
    'blogs' => ['auricity_cms_blogs', 'list', 'Public blog / Knowledge Hub articles. Prefer the blog tools.', 'blog'],
    'broker_training_articles' => ['auricity_training_blogs', 'list', 'Articles for brokers (Broker Knowledge Hub / academy).', 'tb'],
    'home_page' => ['auricity_home_page_config', 'doc', 'Home page: which sections show, their order and layout, logo, favicon, home section texts.', ''],
    'pages' => ['auricity_cms_pages', 'doc', 'Text of each page (about, contact, realtors, properties, projects, services, blogs …) plus each page\'s SEO title (metaTitle) and description (metaDescription). Keyed by page name.', ''],
    'navigation_and_footer' => ['auricity_nav_config', 'doc', 'Top menu, footer columns and links, social links, partner logos.', ''],
    'contact_page' => ['auricity_contact_page_config', 'doc', 'Contact Us page: heading, office details, quick actions, FAQs.', ''],
    'site_settings' => ['auricity_settings', 'doc', 'Website-wide settings: phone, WhatsApp, email, address, free listing limit, login rules, announcement bar, heroBadgeText (homepage top pill; parts split by •, empty hides it).', ''],
    'knowledge_hub' => ['auricity_knowledge_hub_config', 'doc', 'Knowledge Hub page settings and categories.', ''],
    'services' => ['auricity_custom_services', 'doc', 'Services (home loan, legal, interiors …): details of each service, keyed by service id.', ''],
    'realtors' => ['auricity_realtors', 'list', 'Verified realtors / brokers shown on the website.', 'realtor'],
    'club_cards' => ['auricity_club_cards', 'doc', 'Realtor & Affiliate club cards section.', ''],
    'offers' => ['auricity_offers', 'list', 'Offers and deals.', 'offer'],
    'offer_categories' => ['auricity_offer_categories', 'list', 'Offer categories.', 'ocat'],
    'offers_page' => ['auricity_offers_page_config', 'doc', 'Offers page texts.', ''],
    'banner_ads' => ['auricity_banner_ads', 'list', 'Banner ads / sliders.', 'banner'],
    'media_library' => ['auricity_media_library', 'list', 'Media library (images, videos, floor plans).', 'media'],
    'theme' => ['auricity_theme_config', 'doc', 'Colours and fonts. Change only when the owner clearly asks.', ''],
    'leads' => ['auricity_leads', 'inbox', 'Enquiries / leads from the website (name, phone, property, status, notes).', 'lead'],
    'site_visit_bookings' => ['auricity_bookings', 'inbox', 'Service and site-visit bookings.', 'booking'],
    'contact_messages' => ['auricity_contact_messages', 'inbox', 'Messages from the Contact Us form.', 'contact'],
    'offer_claims' => ['auricity_offer_claims', 'inbox', 'People who claimed an offer.', 'claim'],
    'service_provider_registrations' => ['auricity_service_provider_registrations', 'inbox', 'Service providers who registered.', 'sp'],
    'free_property_postings' => ['auricity_free_property_postings', 'inbox', 'Free property posting requests.', 'fpp'],
    'broker_access_requests' => ['auricity_broker_access_requests', 'inbox', 'Brokers asking for access to a project/property.', 'bar'],
    'broker_messages' => ['auricity_broker_messages', 'inbox', 'Messages between admin and brokers.', 'bmsg'],
    'affiliate_referrals' => ['auricity_affiliate_referrals_v1', 'inbox', 'Properties referred by affiliates (deal and payout status).', 'ref'],
    'broker_applications' => ['auricity_broker_applications_v1', 'accounts', 'Broker accounts / applications (status: under_review, approved, rejected).', ''],
    'affiliate_applications' => ['auricity_affiliate_applications_v1', 'accounts', 'Affiliate accounts / applications.', ''],
    'website_users' => ['auricity_account_registry', 'accounts', 'Owners/buyers who registered on the website.', ''],
  ];
}

function mcp_section(string $name): array {
  $s = mcp_sections()[$name] ?? null;
  if (!$s) throw new McpError("Unknown section \"$name\". Use list_sections to see the names.");
  return ['name' => $name, 'key' => $s[0], 'type' => $s[1], 'label' => $s[2], 'prefix' => $s[3]];
}

const MISSING_DOC_MSG = 'This part of the website is still showing its built-in default content, which is not in the database yet. Ask the owner to open it once in the admin panel and save any small change (even the same text again). After that it can be edited from here.';

// ---------------------------------------------------------------------------
// Schemas
// ---------------------------------------------------------------------------
function s_str(string $d, array $extra = []): array { return ['type' => 'string', 'description' => $d] + $extra; }
function s_num(string $d): array { return ['type' => 'number', 'description' => $d]; }
function s_int(string $d): array { return ['type' => 'integer', 'description' => $d]; }
function s_bool(string $d): array { return ['type' => 'boolean', 'description' => $d]; }
function s_list(string $d): array { return ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $d]; }
function s_obj(string $d): array { return ['type' => 'object', 'description' => $d, 'additionalProperties' => true]; }
function s_rows(string $d, array $props): array {
  return ['type' => 'array', 'description' => $d, 'items' => ['type' => 'object', 'properties' => array_map(fn($x) => ['type' => 'string', 'description' => $x], $props)]];
}
function schema(array $props, array $required = []): array {
  $s = ['type' => 'object', 'properties' => $props ?: new stdClass(), 'additionalProperties' => false];
  if ($required) $s['required'] = $required;
  return $s;
}

function property_field_schema(): array {
  return [
    'title' => s_str('Listing title, e.g. "2 BHK Flat in CIDCO N-7 near Garkheda"'),
    'description' => s_str('Full description shown on the property page'),
    'listing_type' => s_str('sale, rent, pg, commercial or plots', ['enum' => ['sale', 'rent', 'pg', 'commercial', 'plots']]),
    'property_type' => s_str('e.g. Apartment, Independent House / Villa, Residential Plot, Commercial Shop, Commercial Office, Industrial / MIDC Plot, Agricultural Land, Penthouse, Co-living / PG'),
    'price' => s_num('Price in rupees as a number (65 lakh = 6500000). For rent: monthly rent.'),
    'price_display' => s_str('Optional price text; made automatically from price, e.g. "₹ 65.00 L"'),
    'locality' => s_str('Area, e.g. CIDCO N-4, Jalna Road, Beed Bypass, Garkheda'),
    'address' => s_str('Full address'),
    'city' => s_str('City (default Chhatrapati Sambhajinagar)'),
    'carpet_area' => s_num('Carpet area in sq.ft'),
    'builtup_area' => s_num('Built-up area in sq.ft'),
    'bedrooms' => s_int('Bedrooms (BHK)'),
    'bathrooms' => s_int('Bathrooms'),
    'balconies' => s_int('Balconies'),
    'furnishing' => s_str('Unfurnished, Semi-Furnished or Fully Furnished'),
    'parking' => s_str('Covered, Open, 2+ Covered or None'),
    'facing' => s_str('e.g. East Facing, North-East Facing'),
    'floor_number' => s_int('Floor number'),
    'total_floors' => s_int('Total floors in the building'),
    'rera_number' => s_str('MahaRERA number'),
    'possession' => s_str('Possession date or text, e.g. "Dec 2027" or "Ready"'),
    'ready_to_move' => s_bool('Ready to move'),
    'maintenance_monthly' => s_num('Monthly maintenance in rupees'),
    'amenities' => s_list('Amenities, e.g. Lift, Power Backup, Gym'),
    'map_link' => s_str('Google Maps link'),
    'video_url' => s_str('YouTube / video link'),
    'display_phone' => s_str('Phone number shown on this listing\'s Call button (blank = website helpline)'),
    'display_whatsapp' => s_str('WhatsApp number for this listing (blank = same as display_phone)'),
    'contact_name' => s_str('Owner / contact person name (kept private in admin)'),
    'contact_phone' => s_str('Owner / contact person phone'),
    'custom_specs' => s_rows('Extra specifications as label/value rows', ['label' => 'e.g. Water supply', 'value' => 'e.g. 24 hours']),
    'nearby_places' => s_rows('Nearby places', ['place' => 'e.g. Prozone Mall', 'distance' => 'e.g. 1.5 km']),
    'published' => s_bool('Show on the website (true) or keep hidden (false)'),
    'approval_status' => s_str('approved, pending or rejected (owner-posted listings wait as pending)', ['enum' => ['approved', 'pending', 'rejected']]),
    'featured' => s_bool('Mark as featured'),
    'show_on_homepage' => s_bool('Show in the home page property section'),
    'verified' => s_bool('Show the Verified badge'),
    'zero_brokerage' => s_bool('Show the 0% brokerage badge'),
    'category' => s_str('Residential, Commercial, Industrial, Plots or Land (made automatically if left out)'),
    'listing_package' => s_str('Owner listing package: ' . package_choices('owner') . ' or none (admin listing, never expires). Broker listings follow the broker\'s package.', ['enum' => [...array_column(packages_all()['owner'], 'id'), 'none']]),
    'valid_until' => s_str('Date the listing goes off the website, e.g. "2027-03-31" (India time). Set automatically from the package if left out.'),
    'extra' => s_obj('Any other field of the property record, as JSON (advanced)'),
  ];
}

function project_field_schema(): array {
  return [
    'name' => s_str('Project name'),
    'builder_name' => s_str('Builder / developer name'),
    'locality' => s_str('Area'),
    'address' => s_str('Full address'),
    'city' => s_str('City (default Chhatrapati Sambhajinagar)'),
    'description' => s_str('Description'),
    'price_range' => s_str('Price text, e.g. "₹ 45 L – 85 L"'),
    'min_price' => s_num('Lowest price in rupees'),
    'max_price' => s_num('Highest price in rupees'),
    'configurations' => s_list('e.g. 1 BHK, 2 BHK, 3 BHK'),
    'unit_plans' => s_rows('Size and price per configuration', ['type' => 'e.g. 2 BHK', 'area' => 'e.g. 850 sq.ft', 'price' => 'e.g. ₹ 52 L']),
    'status' => s_str('e.g. Pre-Launch, Under Construction, Ready to Move, Newly Launched'),
    'rera_number' => s_str('MahaRERA number'),
    'possession_date' => s_str('Possession date'),
    'carpet_area_range' => s_str('e.g. 650 - 1,050 Sq.Ft'),
    'total_area' => s_str('e.g. 3 acres'),
    'total_units' => s_int('Total units'),
    'available_units' => s_int('Units still available'),
    'floors' => s_str('e.g. G + 7'),
    'furnishing' => s_str('Furnishing'),
    'facing' => s_str('Facing'),
    'parking' => s_str('Parking'),
    'amenities' => s_list('Amenities'),
    'exclusive_offer' => s_str('Offer text, e.g. "0% stamp duty for first 10 bookings"'),
    'map_link' => s_str('Google Maps link'),
    'video_url' => s_str('YouTube / video link'),
    'brochure_url' => s_str('Brochure link'),
    'display_phone' => s_str('Phone on this project\'s Call button'),
    'display_whatsapp' => s_str('WhatsApp number for this project'),
    'sales_phone' => s_str('Developer sales phone'),
    'sales_email' => s_str('Developer sales email'),
    'sales_office' => s_str('Sales office address'),
    'custom_specs' => s_rows('Extra specifications', ['label' => 'Label', 'value' => 'Value']),
    'nearby_places' => s_rows('Nearby places', ['place' => 'Place', 'distance' => 'Distance']),
    'featured' => s_bool('Featured project'),
    'published' => s_bool('Show on website'),
    'builder_package' => s_str('Builder package: ' . package_choices('builder') . ' or none. The project hides from visitors after its package date.', ['enum' => [...array_column(packages_all()['builder'], 'id'), 'none']]),
    'package_valid_until' => s_str('Builder package end date, e.g. "2027-12-31" (set automatically from the package if left out)'),
    'extra' => s_obj('Any other field of the project record, as JSON (advanced)'),
  ];
}

function photo_args_schema(): array {
  return [
    'photo_urls' => s_list('Photo links to download and add (public links: website, Google Drive "anyone with link", Dropbox), or /uploads/... URLs from get_uploaded_photos'),
    'remove_photos' => s_list('Photos to remove: their URL, or position numbers like "1", "3"'),
    'photos' => s_list('Replace the whole photo list with exactly these /uploads/... or web URLs, in this order (first = cover photo)'),
  ];
}

function blog_field_schema(): array {
  return [
    'title' => s_str('Blog title'),
    'content' => s_str('Full article text. Use short paragraphs; "### " starts a sub-heading, "- " a point, **bold**, and [words](/properties/... or https://...) is a link.'),
    'excerpt' => s_str('1-2 line summary shown on the blog card'),
    'category' => s_str("For public blogs: \"Real Estate Buyer's Guide\" or \"Real Estate Trends & News\" (other text also works)"),
    'tags' => s_list('Tags'),
    'author' => s_str('Author name (default "Auricity Research Desk")'),
    'author_role' => s_str('Author role'),
    'cover_photo_url' => s_str('Cover photo link (downloaded and stored on the website) or a /uploads/... URL'),
    'slug' => s_str('URL-friendly name; made from the title if left out'),
    'status' => s_str('published (live now), draft (hidden) or scheduled (goes live at publish_at)', ['enum' => ['published', 'draft', 'scheduled']]),
    'publish_at' => s_str('For scheduled posts: date and time in India time, e.g. "2026-12-26 09:00"'),
    'seo_title' => s_str('SEO title (about 50-60 characters)'),
    'meta_description' => s_str('SEO meta description (about 140-160 characters)'),
    'focus_keywords' => s_list('Main search keywords, e.g. "2 BHK flat in CIDCO"'),
    'featured' => s_bool('Show as the featured article'),
    'extra' => s_obj('Any other field of the blog record, as JSON (advanced)'),
  ];
}

// ---------------------------------------------------------------------------
// Tool list
// ---------------------------------------------------------------------------
function mcp_tools(): array {
  static $T = null;
  if ($T !== null) return $T;
  $collectionArg = ['collection' => s_str('public (default) or broker_training', ['enum' => ['public', 'broker_training']])];
  $T = [
    'site_overview' => ['title' => 'Website overview', 'readOnly' => true,
      'description' => 'Quick summary of the website: number of live/hidden/pending properties, projects, blogs, new leads and messages. Good first call.',
      'schema' => schema([]), 'run' => 'tool_site_overview'],
    'find_text' => ['title' => 'Find text on the website', 'readOnly' => true,
      'description' => 'Search all website content for a word or phrase (e.g. an old phone number or a sentence the owner wants changed). Returns the section, item id and path to use with update_section / save_item.',
      'schema' => schema(['text' => s_str('Text to look for (not case sensitive)'), 'limit' => s_int('Max results (default 40)')], ['text']), 'run' => 'tool_find_text'],

    // Properties
    'list_properties' => ['title' => 'List properties', 'readOnly' => true,
      'description' => 'List property listings with id, title, price, locality, photos count and whether it is live. Filter by search text, listing type or status.',
      'schema' => schema([
        'search' => s_str('Words in title, locality, address or description'),
        'listing_type' => s_str('sale, rent, pg, commercial, plots'),
        'status' => s_str('live, hidden, pending, expired or all (default all)', ['enum' => ['live', 'hidden', 'pending', 'expired', 'all']]),
        'limit' => s_int('Default 25, max 100'), 'offset' => s_int('Skip this many (for the next page)'),
      ]), 'run' => 'tool_list_properties'],
    'get_property' => ['title' => 'Get one property', 'readOnly' => true,
      'description' => 'All details of one property by id.', 'schema' => schema(['id' => s_str('Property id')], ['id']), 'run' => 'tool_get_property'],
    'create_property' => ['title' => 'Add a property',
      'description' => 'Add a new property listing. It goes live right away unless published=false. Photos: pass photo_urls (links) or URLs from get_uploaded_photos. Required: title, listing_type, property_type, price, locality.',
      'schema' => schema(property_field_schema() + photo_args_schema(), ['title', 'listing_type', 'property_type', 'price', 'locality']), 'run' => 'tool_create_property'],
    'update_property' => ['title' => 'Edit a property',
      'description' => 'Change any details of an existing property: send only the fields to change. Also: hide/show (published), approve owner listings (approval_status=approved + published=true), add or remove photos.',
      'schema' => schema(['id' => s_str('Property id')] + property_field_schema() + photo_args_schema(), ['id']), 'run' => 'tool_update_property'],
    'delete_property' => ['title' => 'Delete a property', 'destructive' => true,
      'description' => 'Delete a property for good. First call without confirm to see what will be deleted, ask the owner, then call again with confirm=true. To only hide it, use update_property with published=false.',
      'schema' => schema(['id' => s_str('Property id'), 'confirm' => s_bool('true only after the owner said yes in this chat')], ['id']), 'run' => 'tool_delete_property'],

    // Projects
    'list_projects' => ['title' => 'List projects', 'readOnly' => true, 'description' => 'List builder projects.',
      'schema' => schema(['search' => s_str('Words in name, builder or locality'), 'limit' => s_int('Default 25'), 'offset' => s_int('Skip')]), 'run' => 'tool_list_projects'],
    'get_project' => ['title' => 'Get one project', 'readOnly' => true, 'description' => 'All details of one project.',
      'schema' => schema(['id' => s_str('Project id')], ['id']), 'run' => 'tool_get_project'],
    'create_project' => ['title' => 'Add a project', 'description' => 'Add a new builder project. Required: name, locality.',
      'schema' => schema(project_field_schema() + photo_args_schema(), ['name', 'locality']), 'run' => 'tool_create_project'],
    'update_project' => ['title' => 'Edit a project', 'description' => 'Change an existing project: send only the fields to change.',
      'schema' => schema(['id' => s_str('Project id')] + project_field_schema() + photo_args_schema(), ['id']), 'run' => 'tool_update_project'],
    'delete_project' => ['title' => 'Delete a project', 'destructive' => true,
      'description' => 'Delete a project for good. Call without confirm first, ask the owner, then confirm=true.',
      'schema' => schema(['id' => s_str('Project id'), 'confirm' => s_bool('true only after the owner said yes')], ['id']), 'run' => 'tool_delete_project'],

    // Blogs
    'list_blogs' => ['title' => 'List blog posts', 'readOnly' => true,
      'description' => 'List blog posts with status (published / draft / scheduled), date and SEO fields filled or missing.',
      'schema' => schema($collectionArg + ['search' => s_str('Words in title or text'), 'limit' => s_int('Default 25'), 'offset' => s_int('Skip')]), 'run' => 'tool_list_blogs'],
    'get_blog' => ['title' => 'Get one blog post', 'readOnly' => true, 'description' => 'Full text and details of one blog post.',
      'schema' => schema($collectionArg + ['id' => s_str('Blog id')], ['id']), 'run' => 'tool_get_blog'],
    'create_blog' => ['title' => 'Write a blog post',
      'description' => 'Publish a new blog post (or save as draft, or schedule for later) with SEO title, meta description and keywords. Write original, useful, local content (Chhatrapati Sambhajinagar real estate). Required: title, content.',
      'schema' => schema($collectionArg + blog_field_schema(), ['title', 'content']), 'run' => 'tool_create_blog'],
    'update_blog' => ['title' => 'Edit a blog post', 'description' => 'Change an existing blog post: send only the fields to change (status=published to publish a draft).',
      'schema' => schema($collectionArg + ['id' => s_str('Blog id')] + blog_field_schema(), ['id']), 'run' => 'tool_update_blog'],
    'delete_blog' => ['title' => 'Delete a blog post', 'destructive' => true,
      'description' => 'Delete a blog post for good. Call without confirm first, ask the owner, then confirm=true. To only hide it use update_blog with status=draft.',
      'schema' => schema($collectionArg + ['id' => s_str('Blog id'), 'confirm' => s_bool('true only after the owner said yes')], ['id']), 'run' => 'tool_delete_blog'],

    // Photos
    'upload_photos_from_links' => ['title' => 'Save photos from links',
      'description' => 'Download photos from public links and store them on the website. Returns /uploads/... URLs to use in other tools (e.g. home page banner, realtor photo).',
      'schema' => schema(['urls' => s_list('Photo links')], ['urls']), 'run' => 'tool_upload_photos_from_links'],
    'create_photo_upload_link' => ['title' => 'Photo upload link for the phone',
      'description' => 'Make a private link (valid 48 hours) where the owner can pick photos from the phone gallery. Give the link to the owner; when they say done, call get_uploaded_photos with the link_id.',
      'schema' => schema(['purpose' => s_str('What the photos are for, e.g. "2 BHK CIDCO N-7"')]), 'run' => 'tool_create_photo_upload_link'],
    'get_uploaded_photos' => ['title' => 'Photos received on an upload link', 'readOnly' => true,
      'description' => 'Photos the owner uploaded on a link from create_photo_upload_link, in upload order.',
      'schema' => schema(['link_id' => s_str('link_id from create_photo_upload_link')], ['link_id']), 'run' => 'tool_get_uploaded_photos'],

    // Packages
    'list_packages' => ['title' => 'Listing packages and prices', 'readOnly' => true,
      'description' => 'Owner, broker and builder packages with price, validity and limits (photos, listings, featured …), plus whether online payment is on. While it is off, packages are given by the admin.',
      'schema' => schema([]), 'run' => 'tool_list_packages'],
    'update_package' => ['title' => 'Change a package\'s price or limits',
      'description' => 'Change one package (e.g. Broker Professional price, Owner Free photos). Only send what changes. {"hidden": true} takes it off sale; people who have it keep it. Prices are without GST. New prices and limits apply to new buyers. Can also change the "online payment abhi available nahi" note.',
      'schema' => schema([
        'package_id' => s_str('e.g. owner_premium, broker_professional, builder_gold (see list_packages)'),
        'changes' => s_obj('Fields to change, e.g. {"price": 3499, "listings": 12}. Fields: price, days, images, listings, featured, projects, homepageBannerDays, socialPostsPerMonth, video, premiumBadge, name, tag (small label), points (list of extra lines on the price page), hidden …'),
        'payment_note' => s_str('Text shown on paid packages while online payment is off'),
      ]), 'run' => 'tool_update_package'],
    'create_package' => ['title' => 'Add a new package',
      'description' => 'Add a package for owners, brokers or builders to the price page. Ask the owner for name, price (rupees, without GST: GST is added on top) and validity first. Everything else can be left out: it starts like the Free package.',
      'schema' => schema([
        'group' => s_str('Who it is for', ['enum' => PACKAGE_GROUPS]),
        'name' => s_str('Name, e.g. "Gold"'),
        'price' => s_int('Price in rupees without GST (GST is added on top at checkout)'),
        'days' => s_int('Validity in days (6 months = 180, 1 year = 365)'),
        'limits' => s_obj('Other fields as in update_package, e.g. {"listings": 15, "images": 12, "video": true, "points": ["Priority support"]}'),
      ], ['group', 'name', 'price', 'days']), 'run' => 'tool_create_package'],
    'set_broker_package' => ['title' => 'Give a broker a package',
      'description' => 'Set a broker\'s package by hand (e.g. after a cash or bank payment). Packages paid online start by themselves. Their listings follow the new package and end date.',
      'schema' => schema([
        'broker_id' => s_str('Broker id (list_items section broker_applications)'),
        'package' => s_str(package_choices('broker'), ['enum' => array_column(packages_all()['broker'], 'id')]),
        'valid_until' => s_str('End date, e.g. "2027-12-31" (default: package validity from today)'),
      ], ['broker_id', 'package']), 'run' => 'tool_set_broker_package'],

    'list_payments' => ['title' => 'Online payments and GST bills', 'readOnly' => true,
      'description' => 'Package payments made on the website (Razorpay): who paid, package, amount (with GST), status, GST bill number and bill link, refunds, and anything that needs the owner (e.g. a builder payment that must be linked to a project). Read only: money, refunds and payment settings are handled in the admin panel and in Razorpay.',
      'schema' => schema(['search' => s_str('Name, phone, package, bill number …'), 'status' => s_str('Filter', ['enum' => ['paid', 'refunded', 'part_refunded', 'review', 'created']]), 'limit' => s_int('Default 25, max 100'), 'offset' => s_int('Skip')]), 'run' => 'tool_list_payments'],

    // Everything else
    'list_sections' => ['title' => 'List editable sections', 'readOnly' => true,
      'description' => 'All parts of the website that can be read or changed (home page, pages, footer, settings, leads …) with their names.',
      'schema' => schema([]), 'run' => 'tool_list_sections'],
    'get_section' => ['title' => 'Read a section', 'readOnly' => true,
      'description' => 'Read a content block (home_page, pages, navigation_and_footer, contact_page, site_settings, services …). Use path to read a part, e.g. path "about" in pages. For list sections use list_items.',
      'schema' => schema(['section' => s_str('Section name from list_sections'), 'path' => s_str('Optional dot path inside it, e.g. "about" or "footer.columns.0"')], ['section']), 'run' => 'tool_get_section'],
    'update_section' => ['title' => 'Change a section',
      'description' => 'Change a content block. "changes" is merged in: send only fields to change; null removes a field; a list is replaced as a whole (send the full new list). With path, the change applies at that place. Read with get_section first.',
      'schema' => schema([
        'section' => s_str('Section name'),
        'path' => s_str('Optional dot path, e.g. "about" or "footer.columns.1.links"'),
        'changes' => ['description' => 'The new values (JSON object, or any JSON value when replacing at a path)'],
      ], ['section', 'changes']), 'run' => 'tool_update_section'],
    'list_items' => ['title' => 'List items in a section', 'readOnly' => true,
      'description' => 'List items of a list section (leads, site_visit_bookings, contact_messages, realtors, offers, banner_ads, broker_applications …), newest first.',
      'schema' => schema(['section' => s_str('Section name'), 'search' => s_str('Text to filter by'), 'limit' => s_int('Default 25, max 100'), 'offset' => s_int('Skip')], ['section']), 'run' => 'tool_list_items'],
    'get_item' => ['title' => 'Read one item', 'readOnly' => true, 'description' => 'All details of one item in a list section.',
      'schema' => schema(['section' => s_str('Section name'), 'id' => s_str('Item id')], ['section', 'id']), 'run' => 'tool_get_item'],
    'save_item' => ['title' => 'Add or change an item',
      'description' => 'Change an item in a list section (e.g. lead status/notes, approve a broker with status "approved", edit a realtor or offer), or add a new one (leave id empty). "changes" is merged in; null removes a field.',
      'schema' => schema(['section' => s_str('Section name'), 'id' => s_str('Item id (leave empty to add a new item)'), 'changes' => s_obj('Fields to set')], ['section', 'changes']), 'run' => 'tool_save_item'],
    'delete_item' => ['title' => 'Delete an item', 'destructive' => true,
      'description' => 'Delete an item from a list section for good. Call without confirm first, ask the owner, then confirm=true.',
      'schema' => schema(['section' => s_str('Section name'), 'id' => s_str('Item id'), 'confirm' => s_bool('true only after the owner said yes')], ['section', 'id']), 'run' => 'tool_delete_item'],

    // Check the website (owner sent a screenshot or says "this does not show")
    'check_website' => ['title' => 'Find what is wrong on the website', 'readOnly' => true,
      'description' => 'First tool to call when the owner sends a screenshot or says that something does not show, is missing or looks wrong. Checks every property, project and blog post: is it visible to visitors and if not exactly why (hidden, waiting for approval, package over, scheduled), its page link, missing photos / price / area, photo files that no longer exist, empty contact numbers. Each problem comes with the tool that repairs it.',
      'schema' => schema(['search' => s_str('Optional: only items with these words (e.g. the title seen in the screenshot)')]), 'run' => 'tool_check_website'],
    'report_code_problem' => ['title' => 'Note a problem that needs the developer',
      'description' => 'For faults that cannot be repaired with the other tools (a button cut off, a page that breaks, a layout fault). Saves a clear note with page, what was seen and what it should be, so that the developer repairs it in the code. Tell the owner honestly that this one needs a website update.',
      'schema' => schema(['page' => s_str('Page or screen, e.g. "property page on a phone"'), 'seen' => s_str('What the screenshot shows, precisely'), 'wanted' => s_str('How it should be'), 'device' => s_str('Phone / computer, browser')], ['page', 'seen', 'wanted']), 'run' => 'tool_report_code_problem'],

    // Social videos
    'list_social_videos' => ['title' => 'Social videos', 'readOnly' => true,
      'description' => 'All social videos with status (collecting, queued, editing, ready, scheduled, posting, posted, post_failed, failed), posting time, links on Facebook / Instagram / YouTube / Google, plus the settings and whether editor and platforms are connected.',
      'schema' => schema(['limit' => s_int('Default 25'), 'offset' => s_int('Skip')]), 'run' => 'tool_list_social_videos'],
    'create_social_video' => ['title' => 'Make a social video',
      'description' => 'Start a new reel. Give property_id or project_id for a listing video. Returns a private phone link where the owner uploads raw clips; with use_listing_photos=true it can be made from the listing\'s photos at once (start=true). Best results: about 5 planned videos a week, 30-40 seconds, a topic that buyers really ask about, and a hook that names a mistake, a doubt or a number together with the strongest picture. Use only facts from the listing: never invent a price, distance or offer. Hook in simple Hinglish, max 8 words.',
      'schema' => schema(['property_id' => s_str('Property id'), 'project_id' => s_str('Project id'), 'hook' => s_str('On-screen line of the first 3 seconds, max 8 words'), 'title' => s_str('Title (YouTube), max 100 characters'),
        'caption' => s_str('Caption for the posts'), 'hashtags' => s_list('3-6 hashtags'), 'note' => s_str('What the video is about'), 'platforms' => s_list('facebook, instagram, youtube, google (default all)'),
        'use_listing_photos' => s_bool('Use the listing\'s photos too'), 'seconds' => s_int('Length, default 34'), 'start' => s_bool('Start editing now (only when clips are not needed)')]), 'run' => 'tool_create_social_video'],
    'update_social_video' => ['title' => 'Change or steer a social video',
      'description' => 'Change hook, title, caption, hashtags or platforms, and/or do an action: edit (make or remake the film; needed after changing the hook), schedule (post_at or the next free slot), post_now (ask the owner first), hold (do not post).',
      'schema' => schema(['id' => s_str('Video id'), 'hook' => s_str('Hook'), 'title' => s_str('Title'), 'caption' => s_str('Caption'), 'hashtags' => s_list('Hashtags'), 'platforms' => s_list('Platforms'),
        'action' => s_str('edit, schedule, post_now or hold', ['enum' => ['edit', 'schedule', 'post_now', 'hold']]), 'post_at' => s_str('India time, e.g. "2027-01-05 18:30"'), 'confirm' => s_bool('For post_now: true only after the owner said yes')], ['id']), 'run' => 'tool_update_social_video'],

    // Safety
    'get_activity_log' => ['title' => 'Recent changes', 'readOnly' => true,
      'description' => 'Recent actions done through Claude: time, tool, result and whether it changed something (with activity id for undo_change).',
      'schema' => schema(['limit' => s_int('Default 20, max 100'), 'only_changes' => s_bool('Only show actions that changed something')]), 'run' => 'tool_get_activity_log'],
    'undo_change' => ['title' => 'Undo a change', 'destructive' => true,
      'description' => 'Put back what a change (by activity id from get_activity_log) replaced. Call without confirm to see what will be restored, ask the owner, then confirm=true.',
      'schema' => schema(['activity_id' => s_int('Activity id'), 'confirm' => s_bool('true only after the owner said yes')], ['activity_id']), 'run' => 'tool_undo_change'],
  ];
  return $T;
}

// ---------------------------------------------------------------------------
// Helpers shared by the tools
// ---------------------------------------------------------------------------
function ist(string $iso): string {
  $t = strtotime($iso);
  return $t ? gmdate('d M Y, h:i A', $t + 19800) . ' IST' : $iso;
}
function ist_ms(int $ms): string { return gmdate('d M Y, h:i A', intdiv($ms, 1000) + 19800) . ' IST'; }

function page_slice(array $rows, object $a, int $def = 25): array {
  $limit = max(1, min(100, (int)(num_arg($a, 'limit') ?? $def)));
  $offset = max(0, (int)(num_arg($a, 'offset') ?? 0));
  return ['total' => count($rows), 'offset' => $offset, 'items' => array_slice($rows, $offset, $limit),
    'more' => $offset + $limit < count($rows) ? 'More results: call again with offset ' . ($offset + $limit) : null];
}

function text_match($item, string $q): bool {
  if ($q === '') return true;
  $hay = mb_strtolower(enc(mcp_strip_media($item)));
  foreach (preg_split('/\s+/', mb_strtolower($q)) as $w) if ($w !== '' && mb_strpos($hay, $w) === false) return false;
  return true;
}
function mcp_strip_media($v) {
  if (is_string($v)) return strncmp($v, 'data:', 5) === 0 ? '' : $v;
  if (is_array($v)) return array_map('mcp_strip_media', $v);
  if (is_object($v)) { $o = new stdClass(); foreach (get_object_vars($v) as $k => $x) $o->$k = mcp_strip_media($x); return $o; }
  return $v;
}

function require_confirm(object $a, string $what): ?string {
  if (bool_arg($a, 'confirm') === true) return null;
  return "Nothing deleted yet. This will permanently delete: $what\nAsk the owner to confirm. If they say yes, call again with confirm=true.";
}

/** Apply photo_urls / remove_photos / photos args to a list of image URLs. */
function apply_photo_args(array $images, object $a, array &$notes): array {
  if (($set = list_arg($a, 'photos', 60)) !== null) {
    $r = save_photos_from_urls($set);
    foreach ($r['failed'] as $f) $notes[] = $f;
    $images = $r['saved'];
  }
  if (($rm = list_arg($a, 'remove_photos', 60)) !== null) {
    $drop = [];
    foreach ($rm as $x) {
      if (ctype_digit($x) && (int)$x >= 1 && (int)$x <= count($images)) $drop[(int)$x - 1] = true;
      else foreach ($images as $i => $u) if ($u === $x || (is_string($u) && $x !== '' && substr($u, -strlen($x)) === $x)) $drop[$i] = true;
    }
    $images = array_values(array_filter($images, fn($i) => !isset($drop[$i]), ARRAY_FILTER_USE_KEY));
    if ($drop) $notes[] = count($drop) . ' photo(s) removed.';
  }
  if (($add = list_arg($a, 'photo_urls', 40)) !== null && $add) {
    $r = save_photos_from_urls($add);
    $images = array_merge($images, $r['saved']);
    if ($r['saved']) $notes[] = count($r['saved']) . ' photo(s) added.';
    foreach ($r['failed'] as $f) $notes[] = 'Photo not added: ' . $f;
  }
  return array_values($images);
}

function photo_list($v): array { return is_array($v) ? array_values(array_filter($v, 'is_string')) : []; }

function rows_arg(object $a, string $k, array $fields): ?array {
  if (!property_exists($a, $k) || $a->$k === null) return null;
  if (!is_array($a->$k)) throw new McpError("$k must be a list of rows");
  $out = [];
  foreach (array_slice($a->$k, 0, 50) as $r) {
    if (!is_object($r)) continue;
    $row = new stdClass();
    foreach ($fields as $f) $row->$f = mb_substr(trim((string)($r->$f ?? '')), 0, 300);
    if (trim(implode('', (array)$row)) !== '') $out[] = $row;
  }
  return $out;
}

/** Copy the "extra" object onto a record (advanced fields). id and photos are protected. */
function apply_extra(object $rec, object $a): object {
  if (!property_exists($a, 'extra') || $a->extra === null) return $rec;
  if (!is_object($a->extra)) throw new McpError('extra must be a JSON object');
  mcp_reject_placeholders($a->extra);
  $patch = clone $a->extra;
  unset($patch->id);
  return merge_patch($rec, $patch);
}

function link_for(string $type, string $id): string {
  if ($type === 'property' || $type === 'project') {
    $v = mcp_item_get($type === 'property' ? 'auricity_properties' : 'auricity_projects', $id);
    if (is_object($v)) return site_base_url() . listing_path($v, $type);
  }
  return site_base_url() . ($type === 'property' ? '/properties/' : ($type === 'project' ? '/projects/' : '/')) . rawurlencode($id);
}

// ---------------------------------------------------------------------------
// Overview + search
// ---------------------------------------------------------------------------
function tool_site_overview(object $a) {
  [$props, $pState] = mcp_list_get('auricity_properties');
  $live = $hidden = $pending = 0;
  foreach ($props as $p) {
    $ap = get($p, 'approvalStatus') ?? 'approved';
    if ($ap === 'pending') $pending++;
    elseif (get($p, 'published') !== false && $ap === 'approved') $live++;
    else $hidden++;
  }
  [$projects] = mcp_list_get('auricity_projects');
  [$blogs, $bState] = mcp_list_get('auricity_cms_blogs');
  $weekAgo = time() - 7 * 86400;
  $recent = function (string $key) use ($weekAgo) {
    [$items] = mcp_list_get($key);
    $n = 0; $new = 0;
    foreach ($items as $it) {
      $t = strtotime((string)(get($it, 'createdAt') ?? get($it, 'submittedAt') ?? '')) ?: 0;
      if ($t >= $weekAgo) $n++;
      if (in_array(strtolower((string)(get($it, 'status') ?? '')), ['new', ''], true)) $new++;
    }
    return ['total' => count($items), 'last_7_days' => $n, 'status_new' => $new];
  };
  $blogStatus = ['published' => 0, 'draft' => 0, 'scheduled' => 0];
  foreach ($blogs as $b) $blogStatus[blog_status($b)]++;
  return [
    'website' => site_base_url(),
    'properties' => ['live' => $live, 'hidden' => $hidden, 'pending_approval' => $pending, 'total' => count($props)],
    'projects' => count($projects),
    'blogs' => $bState === 'default' ? 'Built-in sample blogs are showing (none saved yet).' : $blogStatus,
    'leads' => $recent('auricity_leads'),
    'site_visit_bookings' => $recent('auricity_bookings'),
    'contact_messages' => $recent(CONTACT_KEY),
    'service_provider_registrations' => $recent('auricity_service_provider_registrations'),
    'india_time_now' => ist(now_iso()),
  ];
}

function tool_find_text(object $a) {
  $q = mb_strtolower(str_arg($a, 'text', 300) ?? '');
  if (mb_strlen($q) < 2) throw new McpError('Give at least 2 characters to search for.');
  $limit = max(1, min(100, (int)(num_arg($a, 'limit') ?? 40)));
  $hits = [];
  $walk = function ($v, string $path, string $section, ?string $id) use (&$walk, &$hits, $q, $limit) {
    if (count($hits) >= $limit) return;
    if (is_string($v)) {
      if (strncmp($v, 'data:', 5) === 0) return;
      $pos = mb_strpos(mb_strtolower($v), $q);
      if ($pos !== false) {
        $start = max(0, $pos - 60);
        $hits[] = ['section' => $section, 'id' => $id, 'path' => $path, 'text' => ($start > 0 ? '…' : '') . mb_substr($v, $start, 180) . (mb_strlen($v) > $start + 180 ? '…' : '')];
      }
      return;
    }
    if (is_array($v) || is_object($v)) foreach ((array)$v as $k => $x) $walk($x, $path === '' ? (string)$k : "$path.$k", $section, $id);
  };
  foreach (mcp_sections() as $name => $s) {
    if (in_array($s[1], ['inbox', 'accounts'], true)) continue;
    if ($s[1] === 'list') {
      [$items] = mcp_list_get($s[0]);
      foreach ($items as $it) $walk($it, '', $name, id_of($it));
    } else {
      $d = mcp_doc_get($s[0]);
      if ($d !== MISSING) $walk($d, '', $name, null);
    }
  }
  return ['found' => count($hits), 'results' => $hits,
    'how_to_change' => 'For list sections use the item tools (update_property, update_blog, save_item) with the id. For other sections use update_section with section and path.'];
}

// ---------------------------------------------------------------------------
// Properties
// ---------------------------------------------------------------------------
function property_state($p): string {
  $ap = get($p, 'approvalStatus') ?? 'approved';
  if ($ap === 'pending') return 'pending';
  if (is_past(get($p, 'expiresAt'))) return 'expired';
  return (get($p, 'published') !== false && $ap === 'approved') ? 'live' : 'hidden';
}

function property_summary($p): array {
  return [
    'id' => id_of($p), 'title' => get($p, 'title'), 'listing_type' => get($p, 'listingType'), 'property_type' => get($p, 'propertyType'),
    'price' => get($p, 'priceDisplay') ?: get($p, 'price'), 'locality' => get($p, 'locality'),
    'bhk' => get($p, 'bedrooms'), 'carpet_area' => get($p, 'carpetArea'), 'photos' => count(photo_list(get($p, 'images'))),
    'state' => property_state($p), 'featured' => (bool)get($p, 'featured'), 'on_homepage' => (bool)get($p, 'showOnHomepage'),
    'posted_by' => get($p, 'ownerUserId') ? 'website user' : (get($p, 'brokerId') ? 'broker' : 'admin'),
    'package' => get($p, 'listingPackage'), 'validity' => package_expiry_text($p),
    'added' => get($p, 'createdAt') ? ist((string)get($p, 'createdAt')) : null, 'link' => link_for('property', id_of($p)),
  ];
}

function tool_list_properties(object $a) {
  [$items, $state] = mcp_list_get('auricity_properties');
  $q = str_arg($a, 'search', 200) ?? '';
  $lt = strtolower(str_arg($a, 'listing_type', 30) ?? '');
  $st = strtolower(str_arg($a, 'status', 20) ?? 'all');
  $rows = [];
  foreach ($items as $p) {
    if ($lt !== '' && strtolower((string)get($p, 'listingType')) !== $lt) continue;
    if ($st !== '' && $st !== 'all' && property_state($p) !== $st) continue;
    if (!text_match($p, $q)) continue;
    $rows[] = property_summary($p);
  }
  return page_slice($rows, $a);
}

function find_or_fail(string $key, string $id, string $what) {
  $it = mcp_item_get($key, $id);
  if ($it === null) throw new McpError("No $what with id \"$id\". Use the list tool to find the right id.");
  return $it;
}

function tool_get_property(object $a) {
  $p = find_or_fail('auricity_properties', (string)str_arg($a, 'id', 200), 'property');
  return ['link' => link_for('property', id_of($p)), 'state' => property_state($p), 'property' => mcp_shrink($p)];
}

/** Write the friendly property fields onto a record. */
function apply_property_fields(object $p, object $a, array &$notes): object {
  $map = ['title' => 'title', 'description' => 'description', 'locality' => 'locality', 'address' => 'address', 'city' => 'city',
    'property_type' => 'propertyType', 'furnishing' => 'furnishing', 'parking' => 'parking', 'facing' => 'facing',
    'rera_number' => 'reraNumber', 'map_link' => 'mapLink', 'video_url' => 'videoUrl', 'display_phone' => 'displayPhone',
    'display_whatsapp' => 'displayWhatsapp', 'category' => 'category', 'price_display' => 'priceDisplay'];
  foreach ($map as $arg => $f) if (($v = str_arg($a, $arg)) !== null) $p->$f = $v;
  if (($v = str_arg($a, 'listing_type', 20)) !== null) {
    $v = strtolower($v);
    if (!in_array($v, ['sale', 'rent', 'pg', 'commercial', 'plots'], true)) throw new McpError('listing_type must be sale, rent, pg, commercial or plots');
    $p->listingType = $v;
  }
  $nums = ['price' => 'price', 'carpet_area' => 'carpetArea', 'builtup_area' => 'builtupArea', 'bedrooms' => 'bedrooms', 'bathrooms' => 'bathrooms',
    'balconies' => 'balconies', 'floor_number' => 'floorNumber', 'total_floors' => 'totalFloors', 'maintenance_monthly' => 'maintenanceMonthly'];
  foreach ($nums as $arg => $f) if (($v = num_arg($a, $arg)) !== null) $p->$f = $v == floor($v) ? (int)$v : $v;
  if (num_arg($a, 'price') !== null && str_arg($a, 'price_display') === null) $p->priceDisplay = price_display((float)$p->price);
  if (($v = str_arg($a, 'possession', 100)) !== null) { $p->possession = $v; $p->possessionDate = $v; }
  $bools = ['ready_to_move' => 'readyToMove', 'published' => 'published', 'featured' => 'featured', 'show_on_homepage' => 'showOnHomepage',
    'verified' => 'verified', 'zero_brokerage' => 'zeroBrokerage'];
  foreach ($bools as $arg => $f) if (($v = bool_arg($a, $arg)) !== null) $p->$f = $v;
  if (($v = str_arg($a, 'approval_status', 20)) !== null) {
    if (!in_array($v, ['approved', 'pending', 'rejected'], true)) throw new McpError('approval_status must be approved, pending or rejected');
    $p->approvalStatus = $v;
    if ($v === 'rejected') $p->published = false;
  }
  if (($v = list_arg($a, 'amenities', 80)) !== null) $p->amenities = $v;
  if (($v = rows_arg($a, 'custom_specs', ['label', 'value'])) !== null) $p->customSpecs = $v;
  if (($v = rows_arg($a, 'nearby_places', ['place', 'distance'])) !== null) $p->nearbyPlaces = $v;
  $cn = str_arg($a, 'contact_name', 120); $cp = str_arg($a, 'contact_phone', 40);
  if ($cn !== null || $cp !== null) {
    $oc = is_object(get($p, 'ownerContact')) ? clone $p->ownerContact : new stdClass();
    if ($cn !== null) $oc->name = $cn;
    if ($cp !== null) { $oc->phone = $cp; if (empty($oc->whatsapp)) $oc->whatsapp = $cp; }
    $p->ownerContact = $oc;
  }
  if (($v = str_arg($a, 'listing_package', 30)) !== null) {
    if ($v === 'none' || $v === '') { unset($p->listingPackage, $p->expiresAt); }
    elseif (package_find('owner', $v)) {
      if (strpos((string)(get($p, 'listingPackage') ?? ''), 'broker_') === 0) throw new McpError('This is a broker listing: change the broker\'s package with set_broker_package.');
      $p->listingPackage = $v;
      if (str_arg($a, 'valid_until') === null) $p->expiresAt = iso_in_days(package_get('owner', $v)['days']);
    } else throw new McpError('listing_package must be one of: ' . package_choices('owner') . ' or none');
  }
  if (($v = str_arg($a, 'valid_until', 40)) !== null) {
    $p->expiresAt = $v === '' ? null : date_arg_iso($v);
    if ($p->expiresAt === null) unset($p->expiresAt);
  }
  $p->images = apply_photo_args(photo_list(get($p, 'images')), $a, $notes);
  $pk = (string)(get($p, 'listingPackage') ?? '');
  if ($pk !== '') {
    $pkg = strpos($pk, 'broker_') === 0 ? broker_package_for((string)get($p, 'brokerId')) : package_with_terms('owner', package_get('owner', $pk), id_of($p));
    if (count($p->images) > $pkg['images']) $notes[] = "Note: the {$pkg['name']} package allows {$pkg['images']} photos; this listing has " . count($p->images) . '.';
  }
  return apply_extra($p, $a);
}

/** "2027-03-31" (India time, end of day) or a full date-time → ISO UTC */
function date_arg_iso(string $v): string {
  $v = trim($v);
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $v .= ' 23:59:59';
  return parse_ist($v);
}

function package_expiry_text($v): ?string {
  $e = get($v, 'expiresAt');
  return is_string($e) && $e !== '' ? (is_past($e) ? 'expired on ' . ist($e) : 'live until ' . ist($e)) : null;
}

function tool_create_property(object $a) {
  $key = 'auricity_properties';
  [$items, $state] = mcp_list_get($key);
  $p = (object)[
    'id' => new_id($key, 'prop'), 'title' => '', 'description' => '', 'price' => 0, 'priceDisplay' => '',
    'propertyType' => 'Apartment', 'listingType' => 'sale', 'locality' => '', 'address' => '', 'mapLink' => '', 'facing' => '',
    'city' => 'Chhatrapati Sambhajinagar', 'reraNumber' => '', 'reraApproved' => false, 'verified' => true, 'zeroBrokerage' => true,
    'featured' => false, 'showOnHomepage' => true, 'published' => true, 'approvalStatus' => 'approved', 'status' => 'Active',
    'images' => [], 'amenities' => [], 'postedBy' => 'Owner', 'readyToMove' => false, 'createdAt' => now_iso(),
  ];
  $notes = [];
  $p = apply_property_fields($p, $a, $notes);
  if (trim((string)$p->title) === '') throw new McpError('title is required');
  if (trim((string)$p->locality) === '') throw new McpError('locality is required');
  if (!property_exists($a, 'category') || $a->category === null) {
    $p->category = $p->listingType === 'plots' ? 'Plots' : ($p->listingType === 'commercial' ? 'Commercial' : 'Residential');
  }
  if ($p->reraNumber !== '') $p->reraApproved = true;
  if (!$p->images) $notes[] = 'No photos yet: add them with update_property (photo_urls) or create_photo_upload_link.';
  $p = property_admin_hook(null, $p);
  mcp_item_put($key, $p, null);
  return ['message' => 'Property added: ' . $p->title . (property_state($p) === 'live' ? ' (live on the website)' : ' (hidden)'),
    'id' => $p->id, 'link' => link_for('property', $p->id), 'photos' => count($p->images), 'notes' => $notes];
}

function tool_update_property(object $a) {
  $key = 'auricity_properties';
  $id = (string)str_arg($a, 'id', 200);
  $before = find_or_fail($key, $id, 'property');
  $p = clone $before;
  $notes = [];
  $p = apply_property_fields($p, $a, $notes);
  if (trim((string)$p->title) === '') throw new McpError('title cannot be empty');
  $p->id = $id;
  $p->updatedAt = now_iso();
  $p = property_admin_hook($before, $p);
  if (enc($p) === enc(with($before, ['updatedAt' => $p->updatedAt]))) return ['message' => 'Nothing changed (the values were already the same).', 'id' => $id];
  mcp_item_put($key, $p, $before);
  return ['message' => 'Property updated: ' . $p->title . ' (' . property_state($p) . ')', 'id' => $id, 'link' => link_for('property', $id), 'photos' => count(photo_list($p->images)), 'notes' => $notes];
}

function tool_delete_property(object $a) {
  $key = 'auricity_properties';
  $id = (string)str_arg($a, 'id', 200);
  $p = find_or_fail($key, $id, 'property');
  if ($msg = require_confirm($a, 'property "' . get($p, 'title') . '" (' . (get($p, 'priceDisplay') ?: '') . ', ' . get($p, 'locality') . ')')) return $msg;
  mcp_item_delete($key, $id, $p);
  return ['message' => 'Property deleted: ' . get($p, 'title'), 'id' => $id];
}

// ---------------------------------------------------------------------------
// Projects
// ---------------------------------------------------------------------------
function project_summary($p): array {
  return ['id' => id_of($p), 'name' => get($p, 'name') ?: get($p, 'title'), 'builder' => get($p, 'builderName'), 'locality' => get($p, 'locality'),
    'price_range' => get($p, 'priceRange'), 'status' => get($p, 'status'), 'photos' => count(photo_list(get($p, 'images'))),
    'published' => get($p, 'published') !== false, 'featured' => (bool)get($p, 'featured'),
    'package' => get($p, 'builderPackage'), 'package_until' => get($p, 'packageExpiry') ? ist((string)get($p, 'packageExpiry')) . (is_past(get($p, 'packageExpiry')) ? ' (expired, hidden)' : '') : null,
    'link' => link_for('project', id_of($p))];
}

function tool_list_projects(object $a) {
  [$items] = mcp_list_get('auricity_projects');
  $q = str_arg($a, 'search', 200) ?? '';
  $rows = [];
  foreach ($items as $p) if (text_match($p, $q)) $rows[] = project_summary($p);
  return page_slice($rows, $a);
}

function tool_get_project(object $a) {
  $p = find_or_fail('auricity_projects', (string)str_arg($a, 'id', 200), 'project');
  return ['link' => link_for('project', id_of($p)), 'project' => mcp_shrink($p)];
}

function apply_project_fields(object $p, object $a, array &$notes): object {
  $map = ['name' => 'name', 'builder_name' => 'builderName', 'locality' => 'locality', 'address' => 'address', 'city' => 'city',
    'description' => 'description', 'price_range' => 'priceRange', 'status' => 'status', 'rera_number' => 'reraNumber',
    'possession_date' => 'possessionDate', 'carpet_area_range' => 'carpetAreaRange', 'total_area' => 'totalArea', 'floors' => 'floors',
    'furnishing' => 'furnishing', 'facing' => 'facing', 'parking' => 'parking', 'exclusive_offer' => 'exclusiveOffer',
    'map_link' => 'mapLink', 'video_url' => 'videoUrl', 'brochure_url' => 'brochureUrl', 'display_phone' => 'displayPhone', 'display_whatsapp' => 'displayWhatsapp'];
  foreach ($map as $arg => $f) if (($v = str_arg($a, $arg)) !== null) $p->$f = $v;
  if (($v = str_arg($a, 'name')) !== null) $p->title = $v;
  if (($v = str_arg($a, 'builder_name')) !== null) $p->developer = $v;
  if (($v = str_arg($a, 'possession_date')) !== null) $p->completionDate = $v;
  foreach (['min_price' => 'minPrice', 'max_price' => 'maxPrice'] as $arg => $f) if (($v = num_arg($a, $arg)) !== null) $p->$f = (int)round($v);
  if (num_arg($a, 'min_price') !== null) $p->startingPrice = $p->minPrice;
  foreach (['total_units' => 'totalUnits', 'available_units' => 'availableUnits'] as $arg => $f) if (($v = num_arg($a, $arg)) !== null) $p->$f = (int)$v;
  foreach (['featured' => 'featured', 'published' => 'published'] as $arg => $f) if (($v = bool_arg($a, $arg)) !== null) $p->$f = $v;
  if (($v = list_arg($a, 'configurations', 30)) !== null) $p->configurations = $v;
  if (($v = list_arg($a, 'amenities', 80)) !== null) $p->amenities = $v;
  if (($v = rows_arg($a, 'unit_plans', ['type', 'area', 'price'])) !== null) $p->unitPlans = $v;
  if (($v = rows_arg($a, 'custom_specs', ['label', 'value'])) !== null) $p->customSpecs = $v;
  if (($v = rows_arg($a, 'nearby_places', ['place', 'distance'])) !== null) $p->nearbyPlaces = $v;
  $sp = str_arg($a, 'sales_phone', 40); $se = str_arg($a, 'sales_email', 160); $so = str_arg($a, 'sales_office', 300);
  if ($sp !== null || $se !== null || $so !== null) {
    $dc = is_object(get($p, 'developerContact')) ? clone $p->developerContact : (object)['phone' => '', 'email' => '', 'salesOffice' => ''];
    if ($sp !== null) $dc->phone = $sp;
    if ($se !== null) $dc->email = $se;
    if ($so !== null) $dc->salesOffice = $so;
    $p->developerContact = $dc;
  }
  if (($v = str_arg($a, 'builder_package', 30)) !== null) {
    if ($v === 'none' || $v === '') { unset($p->builderPackage, $p->packageExpiry); }
    else {
      $known = array_column(packages_all()['builder'], 'id');
      if (!in_array($v, $known, true)) throw new McpError('builder_package must be one of: ' . implode(', ', $known) . ' or none');
      $p->builderPackage = $v;
      if (str_arg($a, 'package_valid_until') === null) $p->packageExpiry = iso_in_days(package_get('builder', $v)['days']);
      if (bool_arg($a, 'featured') === null) $p->featured = package_get('builder', $v)['featured'];
    }
  }
  if (($v = str_arg($a, 'package_valid_until', 40)) !== null) {
    if ($v === '') unset($p->packageExpiry); else $p->packageExpiry = date_arg_iso($v);
  }
  $p->images = apply_photo_args(photo_list(get($p, 'images')), $a, $notes);
  if (!empty($p->builderPackage)) {
    $bp = package_get('builder', (string)$p->builderPackage);
    if (count($p->images) > $bp['images']) $notes[] = "Note: the {$bp['name']} package allows {$bp['images']} photos; this project has " . count($p->images) . '.';
  }
  if ($p->images && (empty($p->bannerImage) || !in_array($p->bannerImage, $p->images, true))) $p->bannerImage = $p->images[0];
  if (!$p->images) unset($p->bannerImage);
  return apply_extra($p, $a);
}

function tool_create_project(object $a) {
  $key = 'auricity_projects';
  $p = (object)['id' => new_id($key, 'proj'), 'name' => '', 'builderName' => '', 'locality' => '', 'city' => 'Chhatrapati Sambhajinagar',
    'priceRange' => '', 'minPrice' => 0, 'maxPrice' => 0, 'configurations' => [], 'images' => [], 'description' => '', 'amenities' => [],
    'status' => 'Under Construction', 'featured' => true, 'published' => true, 'reraNumber' => '', 'possessionDate' => '', 'exclusiveOffer' => '',
    'address' => '', 'mapLink' => '', 'unitPlans' => [], 'customSpecs' => [], 'nearbyPlaces' => [], 'floorPlans' => [], 'videoUrl' => '',
    'createdAt' => now_iso()];
  $notes = [];
  $p = apply_project_fields($p, $a, $notes);
  if (trim((string)$p->name) === '') throw new McpError('name is required');
  mcp_item_put($key, $p, null);
  return ['message' => 'Project added: ' . $p->name, 'id' => $p->id, 'link' => link_for('project', $p->id), 'photos' => count($p->images), 'notes' => $notes];
}

function tool_update_project(object $a) {
  $key = 'auricity_projects';
  $id = (string)str_arg($a, 'id', 200);
  $before = find_or_fail($key, $id, 'project');
  $notes = [];
  $p = apply_project_fields(clone $before, $a, $notes);
  $p->id = $id;
  $p->updatedAt = now_iso();
  mcp_item_put($key, $p, $before);
  return ['message' => 'Project updated: ' . (get($p, 'name') ?: $id), 'id' => $id, 'link' => link_for('project', $id), 'notes' => $notes];
}

function tool_delete_project(object $a) {
  $key = 'auricity_projects';
  $id = (string)str_arg($a, 'id', 200);
  $p = find_or_fail($key, $id, 'project');
  if ($msg = require_confirm($a, 'project "' . (get($p, 'name') ?: $id) . '" (' . get($p, 'locality') . ')')) return $msg;
  mcp_item_delete($key, $id, $p);
  return ['message' => 'Project deleted: ' . (get($p, 'name') ?: $id), 'id' => $id];
}

// ---------------------------------------------------------------------------
// Blogs
// ---------------------------------------------------------------------------
function blog_key(object $a): string {
  return (str_arg($a, 'collection', 30) ?? 'public') === 'broker_training' ? 'auricity_training_blogs' : 'auricity_cms_blogs';
}

/** published / draft / scheduled, the same rule the website uses (see blog_visible in policy.php). */
function blog_status($b): string {
  if (get($b, 'published') === false) return 'draft';
  $at = (string)(get($b, 'publishAt') ?? '');
  if ($at !== '' && ($t = strtotime($at)) && $t > time()) return 'scheduled';
  return 'published';
}

/** "2026-12-26 09:00" in India time → ISO UTC */
function parse_ist(string $s): string {
  $s = trim($s);
  if (preg_match('/(Z|[+-]\d\d:?\d\d)$/', $s)) $t = strtotime($s);
  else $t = strtotime($s . ' +05:30');
  if (!$t) throw new McpError('publish_at is not a date/time I understand. Use e.g. "2026-12-26 09:00".');
  return gmdate('Y-m-d\TH:i:s.000\Z', $t);
}

function blog_summary($b): array {
  return ['id' => id_of($b), 'title' => get($b, 'title'), 'status' => blog_status($b),
    'date' => get($b, 'publishAt') ? ist((string)get($b, 'publishAt')) : (get($b, 'publishedAt') ?? get($b, 'publishDate')),
    'category' => get($b, 'category'), 'words' => str_word_count(strip_tags((string)get($b, 'content'))),
    'seo_title' => get($b, 'seoTitle') ? 'yes' : 'missing', 'meta_description' => get($b, 'metaDescription') ? 'yes' : 'missing',
    'cover_photo' => get($b, 'coverImage') ? 'yes' : 'missing', 'link' => site_base_url() . blog_path($b)];
}

function tool_list_blogs(object $a) {
  [$items, $state] = mcp_list_get(blog_key($a));
  $q = str_arg($a, 'search', 200) ?? '';
  $rows = [];
  foreach ($items as $b) if (text_match($b, $q)) $rows[] = blog_summary($b);
  $out = page_slice($rows, $a);
  if ($state === 'default') $out['note'] = 'No blogs saved yet: the website is showing its built-in sample articles. The first blog saved here replaces those samples.';
  $out['where_on_website'] = site_base_url() . '/knowledge-hub';
  return $out;
}

function tool_get_blog(object $a) {
  $b = find_or_fail(blog_key($a), (string)str_arg($a, 'id', 200), 'blog post');
  return ['status' => blog_status($b), 'blog' => mcp_shrink($b)];
}

function apply_blog_fields(object $b, object $a, string $key, array &$notes): object {
  $training = $key === 'auricity_training_blogs';
  foreach (['title' => 'title', 'content' => 'content', 'category' => 'category', 'author' => 'author', 'author_role' => 'authorRole',
    'seo_title' => 'seoTitle', 'meta_description' => 'metaDescription'] as $arg => $f) {
    if (($v = str_arg($a, $arg, $arg === 'content' ? 200000 : 2000)) !== null) $b->$f = $v;
  }
  if (($v = str_arg($a, 'excerpt', 1000)) !== null) { $b->excerpt = $v; if ($training) $b->summary = $v; }
  if (($v = list_arg($a, 'tags', 30)) !== null) $b->tags = $v;
  if (($v = list_arg($a, 'focus_keywords', 20)) !== null) $b->focusKeywords = $v;
  if (($v = bool_arg($a, 'featured')) !== null) $b->isFeatured = $v;
  if (($v = str_arg($a, 'slug', 120)) !== null) $b->slug = slugify($v);
  if (($v = str_arg($a, 'cover_photo_url', 2000)) !== null) {
    if ($v === '') $b->coverImage = '';
    else {
      $r = save_photos_from_urls([$v]);
      if (!$r['saved']) throw new McpError('Cover photo could not be saved: ' . ($r['failed'][0] ?? $v));
      $b->coverImage = $r['saved'][0];
    }
  }
  $status = str_arg($a, 'status', 20);
  if ($status !== null) {
    if (!in_array($status, ['published', 'draft', 'scheduled'], true)) throw new McpError('status must be published, draft or scheduled');
    if ($status === 'draft') { $b->published = false; unset($b->publishAt); }
    if ($status === 'published') { $b->published = true; unset($b->publishAt); $b->publishedAt = gmdate('Y-m-d', time() + 19800); }
    if ($status === 'scheduled') {
      $at = str_arg($a, 'publish_at', 60);
      if ($at === null || $at === '') throw new McpError('For a scheduled post give publish_at, e.g. "2026-12-26 09:00" (India time).');
      $iso = parse_ist($at);
      if (strtotime($iso) <= time()) throw new McpError('publish_at is in the past. Use status=published to put it live now.');
      $b->published = true; $b->publishAt = $iso; $b->publishedAt = gmdate('Y-m-d', strtotime($iso) + 19800);
    }
  } elseif (($at = str_arg($a, 'publish_at', 60)) !== null && $at !== '') {
    $iso = parse_ist($at);
    $b->publishAt = $iso; $b->publishedAt = gmdate('Y-m-d', strtotime($iso) + 19800);
  }
  if ($training) { if (isset($b->publishedAt)) $b->publishDate = $b->publishedAt; }
  $words = str_word_count(strip_tags((string)($b->content ?? '')));
  $b->readTimeMinutes = max(1, (int)ceil($words / 200));
  if ($training) $b->readingTime = $b->readTimeMinutes . ' min read';
  if (empty($b->excerpt) && !empty($b->content)) {
    $plain = trim(preg_replace('/\s+/', ' ', preg_replace('/^#+\s*/m', '', strip_tags((string)$b->content))));
    $b->excerpt = mb_strlen($plain) > 180 ? mb_substr($plain, 0, 177) . '…' : $plain;
    if ($training) $b->summary = $b->excerpt;
  }
  $b = apply_extra($b, $a);
  if (empty($b->seoTitle)) $notes[] = 'Tip: add seo_title for better Google results.';
  if (empty($b->metaDescription)) $notes[] = 'Tip: add meta_description (140-160 characters).';
  if (empty($b->coverImage)) $notes[] = 'No cover photo: the blog card will show without an image.';
  if ($words < 300) $notes[] = "The article is short ($words words). Google prefers useful articles of 600+ words.";
  return $b;
}

function unique_slug(string $key, string $slug, string $ownId): string {
  [$items] = mcp_list_get($key);
  $taken = [];
  foreach ($items as $it) if (id_of($it) !== $ownId) $taken[(string)get($it, 'slug')] = true;
  $s = $slug; $n = 2;
  while (isset($taken[$s])) $s = $slug . '-' . $n++;
  return $s;
}

function tool_create_blog(object $a) {
  $key = blog_key($a);
  [, $state] = mcp_list_get($key);
  $training = $key === 'auricity_training_blogs';
  $b = (object)['id' => new_id($key, $training ? 'tb' : 'blog'), 'title' => '', 'slug' => '', 'excerpt' => '', 'content' => '',
    'category' => $training ? 'Sales Strategy' : "Real Estate Buyer's Guide", 'author' => 'Auricity Research Desk', 'authorRole' => 'Auricity Team',
    'readTimeMinutes' => 1, 'coverImage' => '', 'publishedAt' => gmdate('Y-m-d', time() + 19800), 'published' => true, 'tags' => [],
    'createdAt' => now_iso()];
  if ($training) $b->targetAudience = 'realtor_academy';
  if (str_arg($a, 'status', 20) === null) $a->status = 'published';
  $notes = [];
  $b = apply_blog_fields($b, $a, $key, $notes);
  if (trim((string)$b->title) === '' || trim((string)$b->content) === '') throw new McpError('title and content are required');
  $b->slug = unique_slug($key, $b->slug !== '' ? $b->slug : slugify((string)$b->title), $b->id);
  if ($state === 'default') $notes[] = 'This is the first saved blog, so the built-in sample articles are no longer shown.';
  mcp_item_put($key, $b, null);
  $st = blog_status($b);
  return ['message' => 'Blog ' . ($st === 'published' ? 'published' : ($st === 'draft' ? 'saved as draft' : 'scheduled for ' . ist((string)$b->publishAt))) . ': ' . $b->title,
    'id' => $b->id, 'slug' => $b->slug, 'status' => $st, 'where_on_website' => site_base_url() . ($training ? '/broker-knowledge-hub' : blog_path($b)), 'notes' => $notes];
}

function tool_update_blog(object $a) {
  $key = blog_key($a);
  $id = (string)str_arg($a, 'id', 200);
  $before = find_or_fail($key, $id, 'blog post');
  $notes = [];
  $b = apply_blog_fields(clone $before, $a, $key, $notes);
  if (str_arg($a, 'slug') !== null || str_arg($a, 'title') !== null && empty($before->slug)) $b->slug = unique_slug($key, $b->slug ?: slugify((string)$b->title), $id);
  $b->id = $id;
  $b->updatedAt = now_iso();
  mcp_item_put($key, $b, $before);
  return ['message' => 'Blog updated: ' . $b->title . ' (' . blog_status($b) . ')', 'id' => $id, 'status' => blog_status($b), 'notes' => $notes];
}

function tool_delete_blog(object $a) {
  $key = blog_key($a);
  $id = (string)str_arg($a, 'id', 200);
  $b = find_or_fail($key, $id, 'blog post');
  if ($msg = require_confirm($a, 'blog post "' . get($b, 'title') . '"')) return $msg;
  mcp_item_delete($key, $id, $b);
  return ['message' => 'Blog deleted: ' . get($b, 'title'), 'id' => $id];
}

// ---------------------------------------------------------------------------
// Photos
// ---------------------------------------------------------------------------
function tool_upload_photos_from_links(object $a) {
  $urls = list_arg($a, 'urls', 25) ?? [];
  if (!$urls) throw new McpError('Give at least one link.');
  $r = save_photos_from_urls($urls);
  $GLOBALS['mcp_changes'] = [];   // files only, nothing to undo in the database
  return ['saved' => array_map(fn($u) => ['path' => $u, 'full_link' => site_base_url() . $u], $r['saved']), 'failed' => $r['failed']];
}

function tool_create_photo_upload_link(object $a) {
  $id = bin2hex(random_bytes(8));
  $token = sign_token('mcp_upload', $id, 48);
  $purpose = str_arg($a, 'purpose', 200) ?? '';
  doc_set('_mcp_upload:' . $id, []);
  return ['link_id' => $id, 'upload_link' => site_base_url() . '/api/mcp-upload?t=' . rawurlencode($token), 'valid_for' => '48 hours', 'purpose' => $purpose,
    'tell_the_owner' => 'Is link ko phone par kholiye, "Photos chuniye" dabaiye aur photos select kijiye. Upload hone ke baad yahan "photos ho gayi" likhiye.'];
}

function tool_get_uploaded_photos(object $a) {
  $id = (string)str_arg($a, 'link_id', 40);
  if (!preg_match('/^[a-f0-9]{16}$/', $id)) throw new McpError('Wrong link_id.');
  $list = doc_get('_mcp_upload:' . $id);
  if ($list === MISSING) throw new McpError('No upload link with this id.');
  $list = is_array($list) ? $list : [];
  return ['count' => count($list), 'photos' => $list,
    'next' => $list ? 'Pass these in photo_urls (property/project) or cover_photo_url (blog).' : 'No photos yet. Ask the owner to upload on the link and tell you when done.'];
}

// ---------------------------------------------------------------------------
// Sections (everything else on the website)
// ---------------------------------------------------------------------------
function tool_list_sections(object $a) {
  $out = [];
  foreach (mcp_sections() as $name => $s) {
    if ($s[1] === 'doc') {
      $d = mcp_doc_get($s[0]);
      $state = $d === MISSING ? 'built-in default (save once in admin panel before editing here)' : 'saved';
    } else {
      [$items, $st] = mcp_list_get($s[0]);
      $state = $st === 'default' ? 'built-in default / empty' : count($items) . ' items';
    }
    $out[] = ['section' => $name, 'kind' => $s[1] === 'doc' ? 'content block (get_section / update_section)' : 'list (list_items / get_item / save_item / delete_item)', 'what' => $s[2], 'state' => $state];
  }
  return $out;
}

function tool_get_section(object $a) {
  $s = mcp_section((string)str_arg($a, 'section', 80));
  if ($s['type'] !== 'doc') throw new McpError("\"{$s['name']}\" is a list: use list_items / get_item.");
  $d = mcp_doc_get($s['key']);
  if ($d === MISSING) return ['section' => $s['name'], 'state' => 'built-in default', 'message' => MISSING_DOC_MSG];
  $path = trim((string)(str_arg($a, 'path', 300) ?? ''), '. ');
  $v = path_get($d, $path);
  if ($v === MISSING) throw new McpError("Path \"$path\" not found. Read without path to see the structure.");
  $shown = mcp_shrink($v);
  $text = enc($shown);
  if (strlen($text) > 60000 && (is_object($v) || is_array($v))) {
    $parts = [];
    foreach ((array)$v as $k => $x) $parts[] = ['path' => ($path === '' ? '' : "$path.") . $k, 'size_kb' => round(strlen(enc(mcp_shrink($x))) / 1024, 1)];
    return ['section' => $s['name'], 'path' => $path, 'message' => 'This part is large. Read one of these smaller parts with path.', 'parts' => $parts];
  }
  return ['section' => $s['name'], 'path' => $path, 'value' => $shown];
}

function tool_update_section(object $a) {
  $s = mcp_section((string)str_arg($a, 'section', 80));
  if ($s['type'] !== 'doc') throw new McpError("\"{$s['name']}\" is a list: use save_item.");
  if (!property_exists($a, 'changes')) throw new McpError('changes is required');
  $changes = $a->changes;
  mcp_reject_placeholders($changes);
  $before = mcp_doc_get($s['key']);
  if ($before === MISSING) {
    if ($s['key'] !== 'auricity_settings') throw new McpError(MISSING_DOC_MSG);
    $before = new stdClass();
  }
  $path = trim((string)(str_arg($a, 'path', 300) ?? ''), '. ');
  $cur = path_get($before, $path);
  if ($cur === MISSING && $path !== '') {
    // allow creating one new field at the end of an existing object
    $parent = strpos($path, '.') === false ? '' : substr($path, 0, strrpos($path, '.'));
    if (!is_object(path_get($before, $parent))) throw new McpError("Path \"$path\" not found. Read the section first.");
    $cur = null;
  }
  $next = is_object($changes) && (is_object($cur) || $cur === null) ? merge_patch($cur, $changes) : $changes;
  $after = path_set($before, $path, $next);
  if (enc($after) === enc($before)) return ['message' => 'Nothing changed (already the same).'];
  if ($s['key'] === 'auricity_home_page_config' && (!is_object($after) || !is_array(get($after, 'sections')))) throw new McpError('The home page needs its "sections" list. Change single sections with a path like "sections.2".');
  mcp_doc_put($s['key'], $after, $before);
  return ['message' => 'Saved: ' . $s['name'] . ($path !== '' ? " → $path" : ''), 'new_value' => mcp_shrink($next), 'check_on' => site_base_url()];
}

function item_summary($it): array {
  $o = ['id' => id_of($it)];
  foreach (['title', 'name', 'heading', 'label', 'propertyTitle', 'serviceTitle', 'userName', 'subject', 'phone', 'userPhone', 'email', 'status', 'dealStatus', 'package', 'packageExpiry', 'createdAt', 'submittedAt', 'date'] as $f) {
    $v = get($it, $f);
    if ($v !== null && $v !== '' && is_scalar($v)) $o[$f] = is_string($v) && mb_strlen($v) > 120 ? mb_substr($v, 0, 117) . '…' : $v;
  }
  foreach (['personal', 'basic'] as $sub) {
    foreach (['fullName', 'name', 'mobile', 'email'] as $f) { $v = get($it, $sub, $f); if (is_string($v) && $v !== '') $o[$f] = $v; }
  }
  return $o;
}

function tool_list_items(object $a) {
  $s = mcp_section((string)str_arg($a, 'section', 80));
  if ($s['type'] === 'doc') throw new McpError("\"{$s['name']}\" is a content block: use get_section.");
  [$items, $state] = mcp_list_get($s['key']);
  $q = str_arg($a, 'search', 200) ?? '';
  $rows = [];
  foreach ($items as $it) if (text_match($it, $q)) $rows[] = item_summary($it);
  $out = page_slice($rows, $a);
  if ($state === 'default' && in_array($s['type'], ['list'], true)) $out['note'] = 'Nothing saved yet: the website shows built-in sample items here. The first item saved replaces them.';
  return $out;
}

function tool_get_item(object $a) {
  $s = mcp_section((string)str_arg($a, 'section', 80));
  if ($s['type'] === 'doc') throw new McpError("\"{$s['name']}\" is a content block: use get_section.");
  $it = find_or_fail($s['key'], (string)str_arg($a, 'id', 200), 'item');
  return ['section' => $s['name'], 'item' => mcp_shrink($it)];
}

function tool_save_item(object $a) {
  $s = mcp_section((string)str_arg($a, 'section', 80));
  if ($s['type'] === 'doc') throw new McpError("\"{$s['name']}\" is a content block: use update_section.");
  $changes = $a->changes ?? null;
  if (!is_object($changes)) throw new McpError('changes must be a JSON object with the fields to set');
  mcp_reject_placeholders($changes);
  $changes = clone $changes;
  unset($changes->id);
  foreach (PASSWORD_FIELDS as $f) unset($changes->$f);
  foreach (['personal', 'basic'] as $sub) if (isset($changes->$sub) && is_object($changes->$sub)) { $changes->$sub = clone $changes->$sub; foreach (PASSWORD_FIELDS as $f) unset($changes->$sub->$f); }
  $id = (string)(str_arg($a, 'id', 200) ?? '');
  $before = $id !== '' ? mcp_item_get($s['key'], $id) : null;
  if ($before === null) {
    if ($s['type'] === 'accounts') throw new McpError('New accounts are made by the person on the website (they choose their own password). Only existing accounts can be changed here.');
    if ($id !== '' && !preg_match('/^[A-Za-z0-9._:-]{1,120}$/', $id)) throw new McpError('id may only use letters, numbers, - _ . :');
    $item = merge_patch((object)['id' => $id !== '' ? $id : new_id($s['key'], $s['prefix'] ?: 'item'), 'createdAt' => now_iso()], $changes);
    mcp_item_put($s['key'], $item, null);
    return ['message' => 'Added to ' . $s['name'], 'id' => $item->id, 'item' => mcp_shrink($item)];
  }
  $item = merge_patch($before, $changes);
  $item->id = $id;
  $item->updatedAt = now_iso();
  if ($s['type'] === 'accounts' && property_exists($changes, 'status')) $item->reviewedAt = now_iso();
  $sync = $s['key'] === 'auricity_broker_applications_v1' && broker_admin_hook($before, $item);
  if ($s['key'] === 'auricity_properties') $item = property_admin_hook($before, $item);
  mcp_item_put($s['key'], $item, $before);
  if ($sync) broker_package_sync_logged($id);
  return ['message' => 'Saved in ' . $s['name'], 'id' => $id, 'item' => mcp_shrink($item)];
}

function tool_delete_item(object $a) {
  $s = mcp_section((string)str_arg($a, 'section', 80));
  if ($s['type'] === 'doc') throw new McpError("\"{$s['name']}\" is a content block: remove parts of it with update_section.");
  $id = (string)str_arg($a, 'id', 200);
  $it = find_or_fail($s['key'], $id, 'item');
  $sum = item_summary($it);
  unset($sum['id']);
  if ($msg = require_confirm($a, $s['name'] . ' item ' . $id . ' ' . enc($sum))) return $msg;
  mcp_item_delete($s['key'], $id, $it);
  return ['message' => 'Deleted from ' . $s['name'] . ': ' . $id];
}

// ---------------------------------------------------------------------------
// Activity log + undo
// ---------------------------------------------------------------------------
function tool_get_activity_log(object $a) {
  $pdo = db();
  mcp_schema($pdo);
  $limit = max(1, min(100, (int)(num_arg($a, 'limit') ?? 20)));
  $only = bool_arg($a, 'only_changes') === true;
  $st = $pdo->prepare('SELECT id, at, tool, ok, summary, changes, undone_by FROM auricity_mcp_log' . ($only ? ' WHERE changes IS NOT NULL' : '') . ' ORDER BY id DESC LIMIT ' . $limit);
  $st->execute();
  $rows = [];
  foreach ($st as $r) {
    $ch = $r['changes'] ? json_decode((string)$r['changes'], true) : [];
    $rows[] = ['activity_id' => (int)$r['id'], 'time' => ist_ms((int)$r['at']), 'tool' => $r['tool'], 'ok' => (bool)$r['ok'], 'result' => $r['summary'],
      'changed' => array_map(fn($c) => ($c['key'] ?? '') . ($c['id'] ? ' #' . $c['id'] : ''), $ch ?: []),
      'undone' => $r['undone_by'] ? 'yes, by activity #' . $r['undone_by'] : null];
  }
  return $rows;
}

function tool_undo_change(object $a) {
  $pdo = db();
  mcp_schema($pdo);
  $id = (int)(num_arg($a, 'activity_id') ?? 0);
  $st = $pdo->prepare('SELECT id, tool, summary, changes, undone_by FROM auricity_mcp_log WHERE id = ?');
  $st->execute([$id]);
  $row = $st->fetch();
  if (!$row || !$row['changes']) throw new McpError("Activity #$id did not change anything that can be undone.");
  if ($row['undone_by']) throw new McpError("Activity #$id was already undone (by #{$row['undone_by']}).");
  $changes = array_reverse(dec((string)$row['changes']) ?: []);
  $warn = [];
  foreach ($changes as $c) {
    $now = $c->id !== null ? mcp_item_get($c->key, (string)$c->id) : mcp_doc_get($c->key);
    if ($now === MISSING) $now = null;
    if (enc($now) !== enc($c->after)) $warn[] = 'It was changed again after this activity' . ($c->id ? " (item {$c->id})" : '') . '; undo will also remove those later changes.';
  }
  $what = "activity #$id ({$row['tool']}: {$row['summary']})";
  if (bool_arg($a, 'confirm') !== true) {
    return "Nothing changed yet. Undo will put back what was there before $what." . ($warn ? "\n" . implode("\n", array_unique($warn)) : '') . "\nAsk the owner; if yes, call again with confirm=true.";
  }
  foreach ($changes as $c) if ($c->key === 'auricity_packages') {   // a package somebody has must not disappear
    $then = packages_build($c->before); $used = packages_usage()[1];
    foreach (PACKAGE_GROUPS as $g) foreach (packages_all()[$g] as $p) if (!empty($used[$p['id']]) && !package_find($g, $p['id'], $then)) throw new McpError("Somebody already has the package \"{$p['name']}\", so it can't be undone. Take it off sale: update_package {$p['id']} changes {\"hidden\": true}.");
  }
  foreach ($changes as $c) {
    if ($c->id !== null) {
      $cur = mcp_item_get($c->key, (string)$c->id);
      if ($c->before === null) { if ($cur !== null) mcp_item_delete($c->key, (string)$c->id, $cur); }
      else mcp_item_put($c->key, to_obj($c->before), $cur);
    } else {
      $cur = mcp_doc_get($c->key);
      if ($c->before === null) { db()->prepare('DELETE FROM auricity_kv WHERE k = ?')->execute([$c->key]); mcp_record_change($c->key, null, $cur, null); }
      else mcp_doc_put($c->key, $c->before, $cur);
    }
  }
  $GLOBALS['mcp_undo_of'] = $id;
  return ['message' => "Undone: $what", 'notes' => array_values(array_unique($warn))];
}

// ---------------------------------------------------------------------------
// Packages
// ---------------------------------------------------------------------------
function tool_list_packages(object $a) {
  $all = packages_all();
  return $all + ['how_it_works' => [
    'owner' => 'Per listing. New owner listings start on owner_free; validity starts when the admin approves. Give Premium with update_property listing_package=owner_premium.',
    'broker' => 'Per broker account. Limits: active listings, photos per property, featured listings. Give a package with set_broker_package.',
    'builder' => 'Per project (admin adds projects). Set with update_project builder_package; the project hides after its date.',
    'price' => 'Prices are without GST. ' . (($g = pay_gst_rate()) ? "$g% GST is added on top at checkout." : 'GST is added on top at checkout.'),
    'payments' => pay_admin_state()['on'] ? 'Online payment is on (' . pay_mode() . ' mode). See list_payments.' : 'Online payment is off: paid plans show "' . $all['paymentNote'] . '"',
  ]];
}

function tool_list_payments(object $a) {
  $want = str_arg($a, 'status', 20); $q = mb_strtolower(str_arg($a, 'search', 200) ?? '');
  $rows = [];
  foreach (pay_rows('1 = 1', [], 500) as $r) {
    if ($want ? $r['status'] !== $want : $r['status'] === 'created') continue;   // unpaid attempts only when asked for
    $p = pay_public($r, true); $act = $p['activation'];
    $row = ['date' => ist_ms($p['paidAt'] ?? $p['createdAt']), 'status' => $p['status'], 'test_payment' => $p['test'], 'customer' => $p['customer']->name, 'phone' => $p['customer']->phone,
      'package' => ucfirst($p['group']) . ' ' . $p['packageName'], 'for' => $p['for'], 'amount_rupees' => $p['amount'], 'refunded_rupees' => $p['refunded'],
      'bill' => $p['invoice']['number'] ?? null, 'bill_link' => $p['invoice'] ? site_base_url() . $p['invoice']['url'] : null, 'valid_until' => !empty($act->until) ? ist($act->until) : null,
      'needs_owner' => $p['problem'] ?: ($p['extraPayments'] ? 'Paid twice: refund the extra payment in Razorpay.' : ($p['status'] === 'paid' && in_array($act->state ?? '', ['needs_project', 'needs_admin'], true) ? $act->message : null))];
    if ($q === '' || mb_strpos(mb_strtolower(enc($row)), $q) !== false) $rows[] = $row;
  }
  $s = pay_admin_state();
  return ['online_payment' => $s['on'] ? "on ({$s['mode']} mode)" : 'off', 'still_missing' => $s['on'] ? [] : $s['problems'], 'received_rupees_total' => $s['received']] + page_slice($rows, $a);
}

/** "owner_free (Free, 30 days), owner_premium (Premium, ₹299, 90 days)" */
function package_choices(string $group): string {
  return implode(', ', array_map(fn($p) => "{$p['id']} ({$p['name']}" . ($p['price'] ? ", ₹{$p['price']}" : '') . ", {$p['days']} days" . ($p['hidden'] ? ', off sale' : '') . ')', packages_all()[$group]));
}
/** Save a changed price list from the connector, with an entry in the activity log. */
function mcp_packages_save(callable $fn): void {
  $before = doc_get('auricity_packages');
  $doc = is_object($before) ? dec(enc($before)) : new stdClass();
  try { $fn($doc); } catch (PackageStop $e) { throw new McpError($e->getMessage()); }
  $old = packages_all();
  mcp_doc_put('auricity_packages', $doc, $before);
  package_terms_stamp($old, packages_all(true));
}
function tool_update_package(object $a) {
  $msg = [];
  $note = str_arg($a, 'payment_note', 300); $id = str_arg($a, 'package_id', 40);
  if ($note === null && ($id === null || $id === '')) throw new McpError('Nothing to change: give package_id + changes, or payment_note.');
  mcp_packages_save(function (object $doc) use ($a, $note, $id, &$msg): void {
    if ($note !== null) { $doc->paymentNote = $note; $msg[] = 'payment note changed'; }
    if ($id === null || $id === '') return;
    if (!package_find(package_group($id), $id)) throw new McpError("Unknown package \"$id\". Use list_packages.");
    if (!is_object($a->changes ?? null)) throw new McpError('changes must be an object, e.g. {"price": 3499}');
    package_put($doc, package_group($id), $id, $a->changes);
    $msg[] = "$id updated";
  });
  return ['message' => 'Packages saved: ' . implode(', ', $msg), 'see_on_website' => site_base_url() . '/packages'];
}
function tool_create_package(object $a) {
  $g = (string)str_arg($a, 'group', 20);
  if (!in_array($g, PACKAGE_GROUPS, true)) throw new McpError('group must be owner, broker or builder');
  $f = is_object($a->limits ?? null) ? clone $a->limits : new stdClass();
  foreach (['name', 'price', 'days'] as $k) { if (!isset($a->$k)) throw new McpError("$k is needed"); $f->$k = $a->$k; }
  $id = package_new_id($g);
  mcp_packages_save(fn(object $doc) => package_put($doc, $g, $id, $f, true));
  return ['message' => "Package \"$f->name\" added", 'package' => package_find($g, $id), 'see_on_website' => site_base_url() . '/packages'];
}

function broker_package_sync_logged(string $brokerId): int {
  $before = [];
  foreach (records_list('auricity_properties') as $r) if (get($r['value'], 'brokerId') === $brokerId) $before[$r['id']] = $r['value'];
  $n = broker_package_sync($brokerId);
  if ($n) foreach (records_list('auricity_properties') as $r) {
    if (isset($before[$r['id']]) && enc($before[$r['id']]) !== enc($r['value'])) mcp_record_change('auricity_properties', $r['id'], $before[$r['id']], $r['value']);
  }
  return $n;
}

function tool_set_broker_package(object $a) {
  $key = 'auricity_broker_applications_v1';
  $id = (string)str_arg($a, 'broker_id', 200);
  $before = find_or_fail($key, $id, 'broker');
  $pk = (string)str_arg($a, 'package', 40);
  if (!in_array($pk, array_column(packages_all()['broker'], 'id'), true)) throw new McpError('package must be one of: ' . package_choices('broker'));
  $item = clone $before;
  $item->package = $pk;
  $until = str_arg($a, 'valid_until', 40);
  if ($pk === 'broker_free') unset($item->packageExpiry);
  else $item->packageExpiry = ($until !== null && $until !== '') ? date_arg_iso($until) : iso_in_days(package_get('broker', $pk)['days']);
  $item->packageSetAt = now_iso();
  $item->updatedAt = now_iso();
  mcp_item_put($key, $item, $before);
  $n = broker_package_sync_logged($id);
  $pkg = package_get('broker', $pk);
  $name = get($item, 'personal', 'fullName') ?: $id;
  return ['message' => "$name is now on {$pkg['name']}" . ($pk !== 'broker_free' ? ' until ' . ist((string)$item->packageExpiry) : ''),
    'limits' => ['active_listings' => $pkg['listings'], 'photos_per_property' => $pkg['images'], 'featured_listings' => $pkg['featured'], 'video' => $pkg['video']],
    'listings_updated' => $n];
}

// ---------------------------------------------------------------------------
// Website check + social videos
// ---------------------------------------------------------------------------
function tool_check_website(object $a) {
  $q = str_arg($a, 'search', 200) ?? '';
  $problems = []; $fine = 0; $list = [];
  $photoGone = function ($u): bool { return is_string($u) && preg_match('#^/uploads/([A-Za-z0-9._-]+)$#', $u, $m) && !is_file(upload_dir() . '/' . $m[1]); };
  foreach ([['auricity_properties', 'property'], ['auricity_projects', 'project']] as [$key, $kind]) {
    [$items] = mcp_list_get($key);
    foreach ($items as $v) {
      if (!text_match($v, $q)) continue;
      $id = id_of($v); $fix = "update_$kind"; $why = [];
      if ($kind === 'property') {
        if ((get($v, 'approvalStatus') ?? 'approved') !== 'approved') $why[] = ['not visible: waiting for approval or rejected', "$fix approval_status=approved, published=true"];
        elseif (get($v, 'published') === false) $why[] = ['not visible: hidden', "$fix published=true"];
        if (is_past(get($v, 'expiresAt'))) $why[] = ['not visible: listing time is over (' . get($v, 'expiresAt') . ')', "$fix valid_until or listing_package"];
        if (!(float)get($v, 'price')) $why[] = ['no price: shows "Price on Request"', "$fix price"];
        if (!(float)(get($v, 'carpetArea') ?: get($v, 'builtupArea'))) $why[] = ['no area', "$fix carpet_area"];
      } else {
        if (get($v, 'published') === false) $why[] = ['marked as hidden', "$fix published=true"];
        if (get($v, 'builderPackage') && is_past(get($v, 'packageExpiry'))) $why[] = ['not visible: builder package is over', "$fix package_valid_until"];
      }
      if (trim((string)get($v, 'locality')) === '') $why[] = ['no locality: missing in the area filter', "$fix locality"];
      $im = images_of($v);
      if (!$im) $why[] = ['no photos', "$fix photo_urls (or create_photo_upload_link)"];
      $gone = array_values(array_filter($im, $photoGone));
      if ($gone) $why[] = [count($gone) . ' photo file(s) no longer exist: ' . implode(', ', array_slice($gone, 0, 5)), "$fix remove_photos, then add new ones"];
      $row = ['kind' => $kind, 'id' => $id, 'title' => get($v, 'title') ?: get($v, 'name'), 'link' => link_for($kind, $id)];
      if ($why) $problems[] = $row + ['problems' => array_map(fn($w) => ['what' => $w[0], 'repair_with' => $w[1]], $why)]; else { $fine++; if ($q !== '') $list[] = $row; }
    }
  }
  [$blogs] = mcp_list_get('auricity_cms_blogs');
  foreach ($blogs as $b) {
    if (!text_match($b, $q)) continue;
    $why = [];
    if (blog_status($b) !== 'published') $why[] = ['what' => 'not visible: ' . blog_status($b), 'repair_with' => 'update_blog status=published'];
    $cover = get($b, 'coverImage') ?: get($b, 'image');
    if (!$cover || $photoGone($cover)) $why[] = ['what' => 'cover photo missing', 'repair_with' => 'update_blog cover_photo_url'];
    if ($why) $problems[] = ['kind' => 'blog', 'id' => id_of($b), 'title' => get($b, 'title'), 'problems' => $why]; else $fine++;
  }
  $site = [];
  $set = doc_get('auricity_settings');
  if (is_object($set)) foreach (['supportPhone' => 'phone', 'whatsappNumber' => 'WhatsApp'] as $f => $n) if (property_exists($set, $f) && trim((string)$set->$f) === '') $site[] = ["what" => "website $n number is empty", 'repair_with' => 'update_section site_settings'];
  $notes = doc_get('_code_notes');
  return ['items_without_problems' => $fine, 'matching_items_that_are_fine' => $list, 'problems' => $problems, 'website' => $site,
    'open_code_notes' => is_array($notes) ? array_slice($notes, -10) : [],
    'next' => 'Compare with the screenshot. Content problems: repair them with the named tool, then give the owner the page link. A layout or button fault that no tool can change: report_code_problem.'];
}
function tool_report_code_problem(object $a) {
  $list = doc_get('_code_notes'); $list = is_array($list) ? $list : [];
  $list[] = (object)['at' => now_iso(), 'page' => str_arg($a, 'page', 200), 'seen' => str_arg($a, 'seen', 1500), 'wanted' => str_arg($a, 'wanted', 1000), 'device' => str_arg($a, 'device', 200) ?? ''];
  doc_set('_code_notes', array_slice($list, -100));
  return ['message' => 'Noted for the developer (note ' . count($list) . '). This part needs a website update; it is not repaired yet.'];
}

function social_row(object $j): array {
  $links = [];
  foreach (get_object_vars($j->results ?? new stdClass()) as $p => $r) $links[$p] = !empty($r->ok) ? ($r->url ?: 'posted') : 'failed: ' . ($r->error ?? '');
  return ['id' => $j->id, 'title' => $j->title, 'hook' => $j->hook, 'status' => $j->status, 'clips' => count($j->clips), 'post_at' => !empty($j->postAt) ? ist($j->postAt) : null,
    'film' => !empty($j->videoUrl) ? site_base_url() . $j->videoUrl : null, 'seconds' => $j->duration ?? null, 'platforms' => $j->platforms, 'posted' => $links ?: null, 'error' => $j->error ?? null];
}
function tool_list_social_videos(object $a) {
  $s = social_settings_public();
  return ['settings' => $s, 'editor' => $s['workerOnline'] ? 'running' : ($s['workerKeySet'] ? 'not seen in the last 3 hours' : 'not connected yet'),
    'platforms_connection' => $s['webhookSet'] ? 'connected through Zapier' : 'not connected yet: finished videos wait'] + page_slice(array_map('social_row', social_jobs()), $a);
}
function social_args(object $a): array {
  return array_filter(['hook' => str_arg($a, 'hook', 120), 'title' => str_arg($a, 'title', 100), 'caption' => str_arg($a, 'caption', 2000), 'note' => str_arg($a, 'note', 1000),
    'hashtags' => list_arg($a, 'hashtags', 10), 'platforms' => list_arg($a, 'platforms', 4)], fn($v) => $v !== null);
}
function tool_create_social_video(object $a) {
  $in = social_args($a);
  foreach (['property_id' => ['propertyId', 'auricity_properties', 'property'], 'project_id' => ['projectId', 'auricity_projects', 'project']] as $k => [$f, $key, $what])
    if ($id = str_arg($a, $k, 120)) { find_or_fail($key, $id, $what); $in[$f] = $id; }
  if (($s = num_arg($a, 'seconds')) !== null) $in['seconds'] = (int)$s;
  $in['useListingPhotos'] = bool_arg($a, 'use_listing_photos') === true;
  $j = social_create($in);
  mcp_record_change(SOCIAL_KEY, $j->id, null, $j);
  $msg = null;
  if (bool_arg($a, 'start')) { $r = social_action($j->id, 'edit'); if (is_string($r)) $msg = $r; else $j = $r; }
  return ['video' => social_row($j), 'start_problem' => $msg, 'clip_upload_link' => social_upload_link($j->id), 'link_valid_for' => '72 hours',
    'tell_the_owner' => 'Ye link phone par kholiye, kachchi clips chuniye (har jagah 5-8 second, phone khada), phir "Ho gaya, video bana do" dabaiye. Baaki apne aap hoga.'];
}
function tool_update_social_video(object $a) {
  $id = (string)str_arg($a, 'id', 120);
  $j = social_job($id); if (!$j) throw new McpError('No social video with this id. Use list_social_videos.');
  $in = social_args($a);
  if ($in) {
    if (in_array($j->status, ['posting', 'posted'], true)) throw new McpError('Already posted: change it on the platform itself.');
    $before = clone $j; $j = social_save(social_apply($j, $in)); mcp_record_change(SOCIAL_KEY, $id, $before, $j);
  }
  $act = str_arg($a, 'action', 20);
  if ($act) {
    if ($act === 'post_now' && bool_arg($a, 'confirm') !== true) return ['video' => social_row($j), 'message' => 'Not posted. This publishes at once on: ' . implode(', ', $j->platforms) . '. Ask the owner, then call again with confirm=true.'];
    $at = str_arg($a, 'post_at', 40);
    $r = social_action($id, $act, $at ? (preg_match('/([+-]\d\d:?\d\d|Z)$/', $at) ? $at : $at . ' +05:30') : null);
    if (is_string($r)) throw new McpError($r);
    $j = $r;
  }
  return ['video' => social_row($j), 'message' => 'Saved'];
}

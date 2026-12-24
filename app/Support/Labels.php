<?php

namespace App\Support;

/**
 * Readable names of tables, fields and events, for the log, the trash and the error messages.
 */
class Labels
{
    public static function table(string $table): string
    {
        return match ($table) {
            'units' => __('Units'),
            'unit_networks' => __('Networks'),
            'categories' => __('Categories'),
            'links' => __('Links'),
            'badges' => __('Badges'),
            'quick_links' => __('Quick links'),
            'footer_links' => __('Footer links'),
            'messages' => __('Messages'),
            'settings' => __('Settings'),
            'users' => __('Users'),
            'link_unit', 'badge_unit', 'quick_link_unit', 'footer_link_unit', 'message_unit', 'user_unit' => __('Unit assignments'),
            default => $table,
        };
    }

    public static function field(string $field): string
    {
        return match ($field) {
            'name' => __('Name'),
            'short_name' => __('Short name'),
            'slug' => __('Address part'),
            'download_enabled' => __('Download enabled'),
            'description' => __('Short description'),
            'sort_order' => __('Order'),
            'unit_id' => __('Unit'),
            'units' => __('Units'),
            'cidr' => __('Network'),
            'networks' => __('Networks'),
            'badges' => __('Badges'),
            'own' => __('Different in a unit'),
            'user_id' => __('User'),
            'title' => __('Title'),
            'icon' => __('Icon'),
            'column' => __('Column'),
            'category_id' => __('Category'),
            'label' => __('Label'),
            'url' => __('Address'),
            'help_url' => __('Help link'),
            'help_text' => __('Help text'),
            'note' => __('Note'),
            'hint' => __('Tooltip'),
            'is_highlighted' => __('Highlighted'),
            'is_shared' => __('Shared by every unit'),
            'link_id' => __('Link'),
            'badge_id' => __('Badge'),
            'quick_link_id' => __('Quick link'),
            'footer_link_id' => __('Footer link'),
            'message_id' => __('Message'),
            'body' => __('Text'),
            'severity' => __('Severity'),
            'starts_on' => __('First day'),
            'ends_on' => __('Last day'),
            'is_active' => __('Active'),
            'logo' => __('Logo'),
            'logo_text' => __('Text next to the logo'),
            'logo_subtext' => __('Its second line'),
            'primary_color' => __('Main colour'),
            'header_color' => __('Header background'),
            'accent_color' => __('Highlight'),
            'page_color' => __('Page background'),
            'header_gradient' => __('Slight transition in the header'),
            'font' => __('Typeface'),
            'columns' => __('Columns'),
            'locale' => __('Language'),
            'color_scheme' => __('Light or dark'),
            'chooser_enabled' => __('Choosing a unit'),
            'chooser_title' => __('Title of the page for choosing'),
            'chooser_text' => __('Explanation below it'),
            'no_unit_title' => __('Title of the message'),
            'no_unit_text' => __('Text of the message'),
            'own_network_only' => __('Each page only from its own network'),
            'username' => __('User name'),
            'password' => __('Password'),
            'role' => __('Role'),
            default => $field,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function events(): array
    {
        return [
            'created' => __('Added'),
            'updated' => __('Changed'),
            'deleted' => __('Moved to the trash'),
            'restored' => __('Restored'),
            'force_deleted' => __('Deleted for good'),
            'saved_file' => __('Saved to a file'),
            'loaded_file' => __('Loaded from a file'),
            'restored_backup' => __('Backup put back'),
            'login' => __('Login'),
            'login_failed' => __('Failed login'),
        ];
    }
}

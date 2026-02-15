# Legistar Event Sync

![Version](https://img.shields.io/badge/version-5.0.0-blue.svg)
![WordPress](https://img.shields.io/badge/wordpress-5.8%2B-blue.svg)
![PHP](https://img.shields.io/badge/php-7.4%2B-purple.svg)
![License](https://img.shields.io/badge/license-GPL%20v2-green.svg)

Automatically sync government meeting events from Legistar to The Events Calendar.

## 🏛️ Overview

Legistar Event Sync connects your WordPress site to Legistar's government meeting database, automatically importing and updating events from Madison and Dane County into The Events Calendar.

Built for civic engagement and government transparency.

## ✨ Features

- ✅ **Automatic Daily Sync** - Events update automatically via WordPress cron
- ✅ **Dual Jurisdiction Support** - Madison and Dane County
- ✅ **Smart Event Management** - Version tracking prevents duplicate work
- ✅ **Intelligent Venue Handling** - Automatic venue creation and deduplication
- ✅ **Custom Taxonomies** - Filter by meeting type and jurisdiction
- ✅ **Rich Event Data** - Agendas, minutes, videos, virtual links
- ✅ **Timezone Aware** - Properly handles America/Chicago (CST/CDT)
- ✅ **Repair Tools** - Fix broken events automatically
- ✅ **Comprehensive Logging** - Debug and monitor sync activity
- ✅ **Fully Accessible** - WCAG 2.1 AA compliant

## 📦 Installation

### Requirements

- WordPress 5.8 or higher
- PHP 7.4 or higher
- [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/) plugin

### Quick Install

1. Download the latest release
2. Go to **Plugins** → **Add New** → **Upload Plugin**
3. Choose the downloaded zip file
4. Click **Install Now** and then **Activate**
5. Go to **Legistar Sync** → **Settings** to configure

See [Installation Guide](docs/INSTALLATION.md) for detailed instructions.

## 🚀 Quick Start

1. Activate the plugin
2. Navigate to **Legistar Sync** → **Settings**
3. Verify API connection with **Test Connection** button
4. Select jurisdictions to sync (Madison, Dane County, or both)
5. Click **Save Settings**
6. Click **Run Sync Now** for initial import

Events will now sync automatically every day!

## 📖 Documentation

- [Installation Guide](docs/INSTALLATION.md)
- [Deployment Guide](docs/DEPLOYMENT.md)
- [Testing Checklist](docs/TESTING.md)
- [API Documentation](docs/API.md)

## 🎨 Usage

### Display Events

Events automatically appear in The Events Calendar views. You can also use the shortcode:

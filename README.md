# 🖥️ IT Inventory Management System

[![PHP Version](https://img.shields.io/badge/PHP-8.3-blue.svg)](https://php.net/)
[![MariaDB Version](https://img.shields.io/badge/MariaDB-11.4-green.svg)](https://mariadb.org/)
[![License](https://img.shields.io/badge/License-MIT-yellow.svg)](#license)

A web-based IT asset inventory application built with PHP, MariaDB, and Bootstrap. It supports local accounts, configured LDAP/Active Directory authentication, inventory tracking, CSV import/export, and role-based access.

## Table of Contents

- [Features](#features)
- [System Requirements](#system-requirements)
- [Installation Guide](#installation-guide)
- [Usage Guide](#usage-guide)
- [Data Management](#data-management)
  - [Device ingestion API and agent](#device-ingestion-api-and-agent)
  - [CSV Import & Export Format](#csv-import--export-format)
- [Login Branding](#login-branding)
- [Inventory Locations](#inventory-locations)
- [LDAP and Directory Authentication](#ldap-and-directory-authentication)
- [Okta and PIV Authentication](okta_piv.md)
- [Security Considerations](#security-considerations)
  - [Security Audit](SECURITY-AUDIT.md)
- [Troubleshooting](#troubleshooting-guide)
- [Performance Notes](#performance-notes)
- [Contributing](#contributing)
- [License](#license)
- [Support](#support)
- [Versioning](#versioning)
- [Important Notes](#important-notes)

## Features

### Inventory Management
- Track make, model, serial number, property number, warranty dates, Use Case, Base Site, Division, and Location.
- Use Case values: Desktop, Laptop, Server, Network Equipment, Storage System, and Development.
- Base Site values: Gaithersburg, Boulder, and NCOE.
- Optional Division values: 771, 775, and 776. Existing items remain unassigned until updated.
- Track active, retired, excess, and repair statuses; assign items to users.
- Add and edit inventory records; record changes in the audit log.

### Accounts and Authentication
- Local authentication with password hashing, password validation, and failed-login lockout.
- LDAP/Active Directory authentication configured by an administrator; supports LDAP, LDAPS, and StartTLS.
- Optional [Okta OIDC single sign-on](okta_piv.md), with PIV authentication enforced by Okta policy.
- Administrators can configure Okta OIDC from User Management; the client secret is encrypted in the database.
- Admin, manager, user, and read-only viewer roles; user management and directory settings are admin-only.
- Optional AD/LDAP administrator and viewer group mappings assign roles at sign-in.
- **New:** Administrators can add a login banner and optional branding image. See [Login Branding](#login-branding).
- Database-backed sessions with a configurable timeout.

### CSV Import and Export
- Import inventory using the documented CSV headers, with validation and duplicate checks for serial and property numbers.
- Review row-level import errors; imported records appear as inventory insert events in the audit log.
- Preview and export records matching the selected filters. Exports use a fixed set of columns and timestamped filenames.

### Search and Dashboard
- Filter inventory by make, model, serial number, property number, Use Case, Base Site, Location, status, and assignee.
- Filter by warranty status, including warranties expiring within 30 days or already expired. The dashboard's warranty card links to active items whose warranties have expired or expire within 30 days.
- Export the current inventory search filters to CSV, including all matching pages.
- View dashboard counts, charts, and recent inventory items.
- Record inventory and account changes in the audit log.

### Security Controls
- CSRF validation for protected forms, prepared database queries, output escaping, and security headers.
- CSV upload size and file-type validation.

## System Requirements

The included Docker configuration uses PHP 8.3 with Apache and MariaDB 11.4. This is the tested deployment.

For a manual deployment, use PHP 8.3, a web server with PHP support, and MariaDB 11.4. Required PHP extensions include PDO MySQL, cURL, OpenSSL, Sodium, sessions, and Fileinfo. The LDAP extension is required for directory authentication.

The browser must support JavaScript and cookies.

### Recommended Server Configuration
```bash
# PHP Settings (php.ini)
memory_limit = 256M
upload_max_filesize = 10M
post_max_size = 10M
max_execution_time = 300
max_input_time = 300
session.gc_maxlifetime = 3600
```

```ini
# MySQL/MariaDB settings (my.cnf)
innodb_buffer_pool_size = 1G
innodb_log_file_size = 256M
max_connections = 200
```

## Installation Guide

### Docker Quick Start
```bash
cp .env.example .env
# Edit .env and set unique, strong DB_PASS and MYSQL_ROOT_PASSWORD values.
# For directory authentication, also set LDAP_ENCRYPTION_KEY (see below).
docker compose up --build -d
docker compose exec app php setup.php
```

The setup command interactively creates the first administrator and does not display or store its password in plaintext. Open `http://localhost:8080/login.php` to sign in. The application port is bound to loopback and is intended for local access.

To stop the stack:
```bash
docker compose down
```

To remove the database volume and reset all data:
```bash
docker compose down -v
```

### Native Server Installation (Non-Docker)

The following steps are for **Ubuntu Server 24.04 LTS with Apache, PHP 8.3, and MariaDB**. The commands install the application under `/var/www/it-inventory` and use Apache's `www-data` account. For a containerized installation, use the Docker Quick Start above.

### 1. Install Ubuntu packages
The commands below use Apache. If you prefer Nginx, replace `apache2 libapache2-mod-php8.3` with `nginx php8.3-fpm` in the package command and replace `apache2` with `nginx` in the `systemctl` command; do not run both web servers on port 80.

```bash
sudo apt update
sudo apt install -y apache2 mariadb-server git unzip curl composer \
    php8.3 libapache2-mod-php8.3 php8.3-mysql php8.3-curl \
    php8.3-ldap php8.3-mbstring php8.3-xml php8.3-zip
sudo systemctl enable --now apache2 mariadb
```

PHP 8.3 includes the required `session`, `fileinfo`, `openssl`, and `sodium` functionality. If `apt` cannot find the `php8.3-*` packages, use an Ubuntu release or an approved PHP repository that provides PHP 8.3; do not substitute an older PHP version.

### 2. Download the Repository
```bash
sudo mkdir -p /var/www/it-inventory
sudo chown "$USER":www-data /var/www/it-inventory
git clone https://github.com/mwilliamsr2019/ITInventory.git /var/www/it-inventory
cd /var/www/it-inventory
composer install --no-dev --optimize-autoloader
sudo chown -R www-data:www-data /var/www/it-inventory
```

### 3. Set Up the Database

#### Create Database and User
```bash
sudo mariadb <<'SQL'
CREATE DATABASE it_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'inventory_user'@'localhost' IDENTIFIED BY 'replace_with_a_strong_password';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX ON it_inventory.* TO 'inventory_user'@'localhost';
FLUSH PRIVILEGES;
SQL
```

#### Configure the Native PHP Environment

PHP does not load `.env` files automatically. Keep the database credentials outside the web root in a protected environment file:

```bash
sudo install -d -o root -g www-data -m 750 /etc/it-inventory
sudo install -o root -g www-data -m 640 /dev/null /etc/it-inventory/it-inventory.env
sudoedit /etc/it-inventory/it-inventory.env
```

Add the following settings, replacing the password with the same value used when creating the MariaDB user. Use `SESSION_COOKIE_SECURE=false` until HTTPS is enabled.

```ini
DB_HOST=localhost
DB_NAME=it_inventory
DB_USER=inventory_user
DB_PASS="replace_with_the_same_strong_password"
DB_CHARSET=utf8mb4
SESSION_COOKIE_SECURE=false
```

`config/database.php` loads this file automatically if it exists, while allowing process environment variables to take precedence. `ITINVENTORY_ENV_FILE` can override the file path. The Apache/PHP-FPM account must be able to read the file; on Debian/Ubuntu this is commonly `www-data`.
Optional `LDAP_ENCRYPTION_KEY` and `OKTA_ENCRYPTION_KEY` values are required before saving directory bind credentials or an Okta client secret. Generate each key once with `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`, store it in this file, and back it up separately. Losing an encryption key prevents decrypting the corresponding saved secret.

#### Import Database Schema
```bash
# Import the database schema
mysql -u inventory_user -p it_inventory < /var/www/it-inventory/sql/schema.sql

# Verify installation
mysql -u inventory_user -p it_inventory -e "SHOW TABLES;"
```

### 4. Application Configuration

The repository includes `config/database.php`, which reads `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET`, and optional authentication settings from the PHP process environment or the protected native environment file. Docker Compose reads its variables from the project `.env` file and passes them to the application container.

Set `LDAP_ENCRYPTION_KEY` in the protected environment file before saving directory bind credentials. See [LDAP and Directory Authentication](#ldap-and-directory-authentication).

After importing `sql/schema.sql` and configuring database access, provision the first administrator from the application directory with `sudo -u www-data php /var/www/it-inventory/setup.php`. The command is CLI-only, prompts for account details and a strong password, and refuses to create another administrator when an active one already exists. Existing installations should rotate any password that may have used the former shipped default before exposing the application.

For Okta single sign-on and PIV enforcement, follow [Okta and PIV Authentication](okta_piv.md). Okta requires the existing database to be migrated before using the new authentication type.

### 5. Web Server Configuration

#### Apache Configuration (the procedure above installs mod_php)
Create `/etc/apache2/sites-available/it-inventory.conf`:
```apache
<VirtualHost *:80>
    ServerName website.example.com
    DocumentRoot /var/www/it-inventory
    
    # Security headers
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set X-XSS-Protection "1; mode=block"
    Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' cdn.jsdelivr.net; font-src 'self' cdn.jsdelivr.net;"
    
    # Directory settings
    <Directory /var/www/it-inventory>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        
        # Deny access to sensitive files
        <Files ~ "^\.">
            Require all denied
        </Files>
        
        <Files ~ "\.(sql|md|txt|log)$">
            Require all denied
        </Files>
    </Directory>
    
    # PHP settings
    php_value upload_max_filesize 10M
    php_value post_max_size 10M
    php_value max_execution_time 300
    
    # Logging
    ErrorLog ${APACHE_LOG_DIR}/it-inventory-error.log
    CustomLog ${APACHE_LOG_DIR}/it-inventory-access.log combined
</VirtualHost>
```

Enable the site and required modules:
```bash
sudo a2ensite it-inventory.conf
sudo a2dissite 000-default
sudo a2enmod headers rewrite
sudo apache2ctl configtest
sudo systemctl reload apache2
```

#### Nginx Configuration
If you choose Nginx instead, install PHP-FPM and use the PHP-FPM socket shown below. Do not install or enable Apache at the same time unless you configure different listen ports.

```bash
sudo apt install -y nginx php8.3-fpm
sudo systemctl enable --now nginx php8.3-fpm
```

Create `/etc/nginx/sites-available/it-inventory`:
```nginx
server {
    listen 80;
    server_name inventory.yourdomain.com;
    root /var/www/it-inventory;
    index index.php index.html;
    
    # Security headers
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' cdn.jsdelivr.net; font-src 'self' cdn.jsdelivr.net;" always;
    
    # Hide nginx version
    server_tokens off;
    
    # Deny access to sensitive files
    location ~ /\. {
        deny all;
        access_log off;
        log_not_found off;
    }
    
    location ~* \.(sql|md|txt|log)$ {
        deny all;
        access_log off;
        log_not_found off;
    }
    
    # Main location
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    
    # PHP processing
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
        
        # Security settings
        fastcgi_param HTTP_PROXY "";
        fastcgi_buffer_size 128k;
        fastcgi_buffers 256 16k;
        fastcgi_busy_buffers_size 256k;
        fastcgi_temp_file_write_size 256k;
        fastcgi_read_timeout 300;
    }
    
    # Static files
    location ~* \.(jpg|jpeg|png|gif|ico|css|js|pdf|doc|docx|xls|xlsx)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }
    
    # Logging
    access_log /var/log/nginx/it-inventory-access.log;
    error_log /var/log/nginx/it-inventory-error.log;
}
```

Enable the site:
```bash
sudo ln -s /etc/nginx/sites-available/it-inventory /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

### 6. File Permissions and Security

Production deployments should contain only the files needed to run the application. Use this chart as a guide:

| Path | Production action |
| --- | --- |
| `/etc/it-inventory/it-inventory.env` | Keep outside the document root; `root:www-data`, mode `640` |
| `.env` | Do not keep in the native document root. For Docker, keep it mode `600` and deny HTTP access |
| `.env.example` | Contains no secrets; remove from release packages or deny HTTP access |
| `.git/`, `.vscode/` | Remove from production release packages |
| `tests/`, `test.php` | Remove from production or deny HTTP access |
| `Dockerfile`, `compose.yaml` | Remove from native production deployments or deny HTTP access |
| `setup.php` | Keep for CLI provisioning and upgrades; it refuses web execution |
| `sql/` | Keep for migrations and backups; deny direct HTTP access |
| `config/`, `includes/`, `classes/` | Keep, but do not make writable by Apache or Nginx |
| `vendor/` | Required at runtime; keep readable but not writable |

#### Harden an Existing Native Installation

Back up the application and database before changing files. If the server is updated from Git, do not remove `.git`; deny it from HTTP instead. If the server is updated by copying release packages, remove Git metadata and development files:

```bash
# Optional for release-package deployments only; this prevents future `git pull`
sudo rm -rf /var/www/it-inventory/.git

# Remove editor metadata and development/test files
sudo rm -rf /var/www/it-inventory/.vscode
sudo rm -rf /var/www/it-inventory/tests
sudo rm -f /var/www/it-inventory/test.php

# Remove container-only files from a native deployment
sudo rm -f /var/www/it-inventory/Dockerfile
sudo rm -f /var/www/it-inventory/compose.yaml

# Optional: remove the non-secret template from a production release
sudo rm -f /var/www/it-inventory/.env.example
```

Do **not** remove `setup.php` or `sql/` unless you have an external, versioned copy and a documented upgrade process. `setup.php` is CLI-only, and `sql/` contains migration files needed by future upgrades.

#### Set Secure File Permissions

Make the application owned by root and readable by the web-server group. The application does not need a writable uploads directory; CSV and branding uploads use PHP temporary storage, and branding images are stored in MariaDB.

```bash
# Keep the application owned by root and readable by the web server group
sudo chown -R root:www-data /var/www/it-inventory

# Allow directory traversal and read access, but no web-server writes
sudo find /var/www/it-inventory -type d -exec chmod 750 {} \;

# Allow file reads, but no web-server writes
sudo find /var/www/it-inventory -type f -exec chmod 640 {} \;

```

For native installations, keep the environment file outside the document root:

```bash
sudo chown root:www-data /etc/it-inventory/it-inventory.env
sudo chmod 640 /etc/it-inventory/it-inventory.env
```

Never make the application tree writable by Apache or Nginx. Verify the result:

```bash
sudo find /var/www/it-inventory -type d -printf '%M %u:%g %p\n' | head
sudo find /var/www/it-inventory -type f -printf '%M %u:%g %p\n' | head
```

If development files remain in the document root, deny them in Apache:

```apache
<FilesMatch "^(Dockerfile|compose\.yaml|composer\.(json|lock)|test\.php|\.env.*)$">
    Require all denied
</FilesMatch>
<Directory /var/www/it-inventory/tests>
    Require all denied
</Directory>
<Directory /var/www/it-inventory/.git>
    Require all denied
</Directory>
```

The Apache and Nginx examples already deny direct access to SQL, Markdown, text, log, and dot files. Add equivalent rules for any development-only files that remain in the document root, then validate and reload the web server:

```bash
sudo apache2ctl configtest
sudo systemctl reload apache2
# Or for Nginx:
# sudo nginx -t
# sudo systemctl reload nginx
```

### 7. SSL/TLS Configuration (Production)

#### Using Let's Encrypt (Recommended)
```bash
# Install Certbot (choose the plugin for the web server in use)
sudo apt install -y certbot python3-certbot-apache  # For Apache
# sudo apt install -y certbot python3-certbot-nginx # For Nginx

# Obtain SSL certificate
sudo certbot --apache -d inventory.yourdomain.com  # For Apache
# sudo certbot --nginx -d inventory.yourdomain.com # For Nginx

# Auto-renewal is configured automatically
```

#### Manual SSL Configuration
Update your web server configuration to include SSL settings and redirect HTTP to HTTPS.

The included Compose stack serves HTTP only and binds its application port to `127.0.0.1`. For production, keep that port private, place the application behind a TLS-terminating reverse proxy, redirect public HTTP traffic to HTTPS, and set `SESSION_COOKIE_SECURE=true` in the application environment. The application emits HSTS only when HTTPS is detected or this setting is enabled; configure HSTS on the public TLS endpoint only.

After HTTPS is working, set `SESSION_COOKIE_SECURE=true` in `/etc/it-inventory/it-inventory.env` and reload the web server.

## Usage Guide

### 🔑 First Login and Security Setup

#### AD/LDAP group role mapping

Under **User Management > Directory Settings**, configure the secure directory connection and enter both the **Administrator group DN** and **Viewer group DN**. For example, use `cn=divAdmins,ou=771,dc=example,dc=com` and `cn=771Users,ou=771,dc=example,dc=com`. Save the settings after testing the connection. Maintain a separate local administrator account for recovery.

When both DNs are configured, only direct members of either group may sign in through the directory. Administrator membership takes precedence if both match; viewer membership permits reading and exporting inventory but not adding, editing, or importing it. The bind account must be able to search the user and read the `memberOf` attribute; generic LDAP servers need support for `memberOf`, such as the OpenLDAP memberOf overlay. Nested group membership is not included.

Directory roles and the built-in **Administrators** and **Viewers** group affiliations are updated on successful sign-in, including for previously provisioned users. Other local group affiliations are preserved. Changes or removal from a group take effect at the next sign-in; existing sessions remain active until logout or expiry. Local and Okta accounts are unaffected. Leaving both DNs blank retains the previous unrestricted directory role behavior; entering only one is not allowed.

Existing databases are upgraded automatically when the application database user has `ALTER` permission. Otherwise, apply `sql/migrations/2026-12-20-add-directory-group-roles.sql` with an appropriately privileged account before deploying. The connection test verifies the bind only, not group membership or mappings.

#### Initial Access
1. From the application directory, provision an administrator using `sudo php setup.php` from the server CLI.
   ```text
   tester@website:/var/www/it-inventory$ sudo php setup.php
   IT Inventory Management System - Administrator Provisioning
   ===========================================================

   No active administrator account exists. Create the first administrator.
   Username:
   ```
2. Navigate to your installation URL: `https://website.example.com/login.php`.
3. Sign in with the credentials entered during provisioning.

#### Security Checklist for New Installations
```bash
# 1. Use a unique, strong administrator password
# 2. Create and test a second administrator account for recovery
# 3. Configure LDAP/Active Directory if using directory authentication
# 4. Set up regular backups
# 5. Review user permissions and groups
```

### 📝 Adding Inventory Items

#### Step-by-Step Process
1. **Navigate**: Click "Add Item" in the main navigation sidebar
2. **Required Fields**: Fill in all fields marked with * (asterisk):
   - Make (manufacturer)
   - Model
   - Serial Number or Asset Tag (each must be unique when supplied)
   - Use Case (Desktop, Laptop, Server, etc.)
   - Base Site (Gaithersburg, Boulder, or NCOE)
   - Location
3. **Optional Information**:
   - Property Number (unique when supplied)
   - Division (771, 775, or 776)
   - Warranty End Date (YYYY-MM-DD format)
   - Excess Date (for disposal planning)
   - Purchase details (date, cost, vendor)
   - Assignment to users
   - Additional description
4. **Validation**: System automatically validates:
   - Duplicate serial/property numbers
   - Date format correctness
   - Required field completion
5. **Save**: Click "Add Item" to save with automatic audit logging

#### Editing Inventory Items
1. Open **Inventory** from the sidebar.
2. Select the pencil (**Edit**) button for the item.
3. Update the item details, including the required **Base Site**.
4. Click **Save Changes**. The application validates required fields, unique serial and property numbers, and date formats before saving.

Items entered before Base Site was added may show `-`; select the correct site when editing those records.
Division is optional and appears as unassigned on the dashboard when not set. Existing databases are updated automatically when the application database user has `ALTER` permission; otherwise, an administrator must apply `sql/migrations/2026-12-20-add-division.sql` before deploying this version.

### 👥 User Management (Admin Only)

#### Creating Users
1. **Navigate**: Open **User Management** and choose **Add User**
2. **User Details**:
   - Username (unique)
   - Email address (validated format)
   - First and Last name
   - Authentication type (Local or configured LDAP/Active Directory)
3. **Role Assignment**:
   - **Admin**: Full system access
   - **Manager** and **User**: Available account roles; inventory pages require a signed-in account
4. **Group Membership**: Optionally assign the user to groups
5. **Local Passwords**: The application generates a temporary password and displays it in the creation result. Share it securely with the user.
6. **Directory Users**: Authenticate against the configured directory; their directory password is not stored locally.

#### Security Best Practices
```bash
# Regular user maintenance
- Review user activity logs monthly
- Disable inactive accounts after 90 days
- Use strong, unique passwords for local accounts
- Protect and rotate directory credentials and the `LDAP_ENCRYPTION_KEY`
```

### 📤 Exporting Data

#### Export Options
1. **Navigate**: Open **Export CSV** from the sidebar
2. **Filter Selection**:
   - Make, model, serial number, and property number
   - Use Case, Base Site, Location, status, and assignee
3. **Preview**: Review up to 10 matching rows
4. **Download**: Export the filtered records; the CSV uses fixed columns and a timestamped filename

### Inventory Search and Filtering

#### Search Capabilities
- **Filters**: Search by make, model, serial number, property number, Use Case, Base Site, Location, status, and assignee
- **Combined criteria**: Multiple supplied filters are applied together
- **Export Results**: Export filtered results directly to CSV

#### Search Examples
```
# Find all Dell laptops in Main Office
Make: Dell, Use Case: Laptop, Location: Main Office

# Find assigned items for specific user
Assigned To: john.doe, Status: active
```

## Data Management

Data Management covers the two ways to add and maintain inventory data: automated device ingestion from authorized clients and CSV import or export for bulk updates and reporting.

### Device ingestion API and agent

The agent runs [Asset_Gather](https://github.com/mwilliamsr2019/Asset_Gather) on a remote Linux device and sends its `chassis.json` data to the inventory API. Asset Tag is distinct from Property Number. Serial Number and Asset Tag are each unique when present; at least one usable identifier is required.

### Configure the server

The API is disabled until all three server settings are configured:

| Setting | Value |
| --- | --- |
| `INGEST_API_USER_ID` | Numeric ID of an active application user used for ingestion audit records |
| `INGEST_API_TOKEN` | A random secret with at least 32 characters |
| `INGEST_API_PUBLIC_URL` | The complete HTTPS URL that clients will call |

#### Existing installations

Back up the database, then apply `sql/migrations/2026-12-27-add-asset-ingestion.sql` once using a database account with `ALTER` and `UPDATE` privileges. **New installations already include this schema.**

Find an active user ID:

```bash
mysql -u inventory_user -p it_inventory \
  -e "SELECT id, username, role FROM users WHERE is_active = 1;"
```

Use a dedicated service user when possible. Generate a token and keep it private:

```bash
openssl rand -hex 32
```

#### Native Apache or Nginx installation

Edit the protected environment file created during installation:

```bash
sudoedit /etc/it-inventory/it-inventory.env
```

Add these settings, replacing the example values:

```ini
INGEST_API_USER_ID=123
INGEST_API_TOKEN=replace-with-the-generated-token
INGEST_API_PUBLIC_URL=https://website.example.com/api/ingest.php
```

Restart the web service so PHP loads the new values:

```bash
sudo systemctl restart apache2
# Or, for Nginx/PHP-FPM:
# sudo systemctl restart nginx php8.3-fpm
```

Sign in as an administrator and open **Administration > Inventory API**. The page should now show the configured API URL. Use **Reveal token** to copy the token for the client configuration.

#### Docker installation

Add the same settings to the project `.env` file:

```ini
INGEST_API_USER_ID=123
INGEST_API_TOKEN=replace-with-the-generated-token
INGEST_API_PUBLIC_URL=https://website.example.com/gather
```

Recreate the application:

```bash
docker compose --env-file .env up -d --build app
```

For Docker, the public URL must be an HTTPS reverse-proxy URL. The application container itself listens on HTTP and must not be exposed directly to the network. The optional `ingest-proxy` Compose profile can expose `/gather`; configure its certificate and private key under `.local/ingest-tls/` before enabling it:

```bash
docker compose --env-file .env --profile ingest-proxy up -d ingest-proxy
```

### Configure the client

Install Python 3 and `dmidecode`, then place `asset_gather.py` from Asset_Gather and `agents/asset_agent.py` from this repository in a root-controlled directory. Create a root-only configuration file:

```bash
sudo install -d -m 700 /root/it-inventory
sudo install -m 700 asset_gather.py /root/it-inventory/asset_gather.py
sudo install -m 700 agents/asset_agent.py /root/it-inventory/asset_agent.py
sudo install -m 600 /dev/null /root/it-inventory/agent.env
sudoedit /root/it-inventory/agent.env
```

Enter the same URL and token configured on the server:

```sh
IT_INVENTORY_COLLECTOR='/root/it-inventory/asset_gather.py'
IT_INVENTORY_API_URL='https://website.example.com/api/ingest.php'
IT_INVENTORY_API_TOKEN='paste-the-server-token-here'
```

For the Docker HTTPS proxy, use `https://website.example.com/gather` instead of `/api/ingest.php`. The client URL must match `INGEST_API_PUBLIC_URL` exactly.

If the server uses a self-signed certificate, securely copy only the public certificate to the client and add:

```sh
IT_INVENTORY_CA_FILE='/root/it-inventory/cert.pem'
```

Run the agent as root without leaving the token in the interactive shell:

```bash
sudo bash -c '
  set -a
  . /root/it-inventory/agent.env
  set +a
  exec python3 /root/it-inventory/asset_agent.py
'
```

The URL in `IT_INVENTORY_API_URL` must exactly match `INGEST_API_PUBLIC_URL`. Use HTTPS for all non-loopback connections. The token grants write access to inventory; restrict the configuration file, never commit it, and rotate the token on the server and clients if it is exposed.

The collector uses the System Information manufacturer (falling back to the chassis manufacturer) and Product Name. The website displays the manufacturer as **Make** and the product name as **Model**. If the product name is unavailable or a placeholder, the agent prompts for a model; for unattended use, provide `--model` or `IT_INVENTORY_MODEL`. `--model` also overrides a collected product name.

The agent prompts for Use Case, Location, and Base Site; press Enter to use `Desktop`, `BLDG/225`, and `Gaithersburg`, respectively. Override them with `--use-case`, `--location`, and `--site`. For scheduled use, set `IT_INVENTORY_API_URL` and `IT_INVENTORY_API_TOKEN` through a protected service environment and add `--non-interactive`; optional `IT_INVENTORY_USE_CASE`, `IT_INVENTORY_LOCATION`, and `IT_INVENTORY_SITE` override the defaults. The default collector path is `./asset_gather.py`; set `IT_INVENTORY_COLLECTOR` or use `--collector` to change it. The command-line option takes precedence. `--report /path/to/chassis.json` submits an existing report instead. Reports contain asset identifiers and should be protected. The agent verifies HTTPS certificates, does not follow redirects, and allows HTTP only for loopback testing. When using the optional proxy, supply its `/gather` URL and, for a self-signed certificate, add `--ca-file /secure/path/cert.pem`.

If firmware returns a blank value or a placeholder such as `Default string`, the agent prompts for a manufacturer or chassis type when needed, and for a serial number. You may leave the serial number blank and provide an asset tag instead; at least one must be a real, stable identifier. For unattended runs, supply missing values with `--manufacturer`, `--chassis-type`, `--serial-number`, or `--asset-tag`, or through the corresponding `IT_INVENTORY_MANUFACTURER`, `IT_INVENTORY_CHASSIS_TYPE`, `IT_INVENTORY_SERIAL_NUMBER`, and `IT_INVENTORY_ASSET_TAG` environment variables. Protect configuration containing device identifiers.

The API accepts a JSON object containing `manufacturer`, `type`, `serial_number`, `asset_tag`, `model`, `use_case`, `location`, and `site`, plus optional `product_name`, authenticated with `Authorization: Bearer <token>`. A usable `product_name` replaces `model` on creation and updates; the agent sends its chosen model as `product_name` when the collector reports a usable product name. Without it, existing models are preserved for compatibility with older agents. The API creates a missing location and a new inventory item, or updates a matching item's manufacturer, chassis type, and missing identifiers. For Dell manufacturers (`Dell`, `Dell Inc`, `Dell Inc.`, or `Dell Technologies`, case-insensitive), a usable ingested asset tag also replaces the property number on creation and updates. If the tag is missing or the manufacturer is not Dell, the property number is preserved. Existing use case, location, site, and other manually maintained fields are preserved. An identifier already belonging to another item, conflicting identifiers, an inactive location, or a deleted matching item results in HTTP 409; no automatic merge or restoration occurs. Successful creation returns HTTP 201 and `{\"id\": ..., \"result\": \"created\"}`; updates return HTTP 200 and `\"updated\"`. Validation errors return HTTP 422. All successful writes are audited under the configured user.

### CSV Import & Export Format

Use CSV import to add inventory in bulk. Use export to create filtered reports or backups. Exported CSV files use compatible import columns, so they can be imported into another or empty installation; importing them into the same database will reject rows whose serial numbers, property numbers, or asset tags already exist. The export-only `created_at` column is ignored during import.

Use the exact header names shown below. Headers are case-sensitive for display-name columns, and spaces must remain spaces; do not replace them with URL-encoded `+` characters. Put one inventory item on each row and quote any value containing a comma.

#### Required Fields
- Make
- Model
- Serial Number or Asset Tag (at least one; both may be supplied)
- Use Case (must be: Desktop, Laptop, Server, Network Equipment, Storage System, Development)
- Base Site (Gaithersburg, Boulder, or NCOE)
- Location

#### Optional Fields
- Property Number
- Asset Tag
- Division (771, 775, or 776)
- Warranty End Date (YYYY-MM-DD format)
- Excess Date (YYYY-MM-DD format)
- On Site (`Yes`/`No`; exported `1`/`0` values are also accepted)
- Description
- Assigned To
- Purchase Date (YYYY-MM-DD format)
- Purchase Cost (numeric)
- Vendor
- Status (active, retired, excess, repair)

#### Sample CSV
```csv
Make,Model,Serial Number,Property Number,Asset Tag,Warranty End Date,Excess Date,Use Case,Base Site,Division,Location,On Site,Description,Assigned To,Purchase Date,Purchase Cost,Vendor,Status
Dell,OptiPlex 7090,ABC123456789,PROP-001234,ASSET-001,2027-12-31,,Desktop,Gaithersburg,771,Main Office,Yes,Standard desktop computer,John Doe,2023-01-15,899.99,Dell Technologies,active
HP,ProBook 450,XYZ987654321,PROP-001235,ASSET-002,2027-06-30,,Laptop,Boulder,775,Remote Office,No,Standard laptop,Jane Smith,2023-03-20,1299.99,HP Inc,active
```

#### Import Workflow

1. Download the current CSV template from **Import CSV**, or create a file using the headers and sample above.
2. Use UTF-8 encoding, one inventory item per row, and valid `YYYY-MM-DD` dates.
3. Check required fields and duplicate serial numbers, property numbers, and asset tags before uploading. Locations that do not exist are created during import.
4. Open **Import CSV** from the sidebar, select the file, and click **Import CSV**.
5. Review the result and any row-level errors. Successful imports are recorded as inventory insert events in the audit log.

Each import is limited to 10 MB and 10,000 rows. Rows with duplicate identifiers, invalid dates, invalid use cases or sites, or missing required fields are rejected while other valid rows may still be imported.

## Login Branding

Administrators can customize the sign-in page under **Administration > Login Branding**. The optional login banner is plain text displayed above the sign-in form; leave it empty to hide the banner. Banner text must be valid UTF-8 and may contain from 0 to 4,000 characters.

The optional branding image must be PNG, JPEG, GIF, or WebP. There is no minimum image size, but the maximum is 1 MB, 4,096 pixels per side, and 10 megapixels. Images are stored in MariaDB; the application does not need a branding upload directory or write access to the application tree.

## Inventory Locations

On the inventory add and edit forms, select an active location or type a new one. Location names are trimmed and matched case-insensitively; an existing name is reused instead of creating a duplicate. A new location is saved when the inventory item is saved. Inactive locations remain available when editing an item that already uses one, so existing assignments are preserved.

### Existing installations

Back up the database and apply `sql/migrations/2026-12-27-login-branding-locations.sql` before deploying the login branding and location changes. This migration creates the login branding table, renames `Remote Office 1` to `Remote Office` while preserving inventory assignments, and removes `Remote Office 2` if unused. If `Remote Office 2` is assigned, it is made inactive instead of being deleted. If the migration reports duplicate location names under case-insensitive comparison, resolve the duplicates and their inventory references before retrying. **New installations include the schema and updated default locations.**

## LDAP and Directory Authentication

### Configure Active Directory or LDAP
1. Generate a 32-byte encryption key: `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`
2. Set `LDAP_ENCRYPTION_KEY` in the environment or Docker `.env`, then restart the app. **This key is required before saving a directory bind password.**
   ```bash
   docker compose up -d --force-recreate app
   ```
3. Sign in as an administrator and open **User Management → Directory Settings**.
4. Enter the directory host, LDAPS/StartTLS transport, search base, bind account, and attribute mappings. Use **Test connection**, then save.
5. In **User Management → Add User**, select **Active Directory / LDAP** as the authentication type and create the local application profile for that directory account.

The bind password is stored encrypted in the database. Keep `LDAP_ENCRYPTION_KEY` backed up and private; losing it prevents decrypting the saved bind password. LDAP user logins use the configured username attribute and create an application user record on first successful login. Use a valid TLS certificate trusted by the application container.

### LDAP Group Mapping
When both Administrator and Viewer group DNs are configured, direct LDAP group membership determines the user's role and local group affiliations at sign-in. Users in neither group are denied access; Administrator takes precedence if both match.

## Security Considerations

### Authentication audit upgrade

For an existing database, back it up and apply
`sql/migrations/2026-12-27-authentication-audit.sql` before deploying this
version. The migration creates `authentication_audit_log` and removes
`password_hash` fields from existing user audit values. Protect and handle
older backups separately under your retention policy; the migration cannot
modify them. New installations include the table in the schema.

Successful and unsuccessful sign-ins, sign-outs, and local password changes
are recorded in `authentication_audit_log`. Successful sign-in and password
changes require an audit write; inventory and administrator user changes are
rolled back if their audit write fails. Sign-out remains available and audit
write failures are reported to the application error log. Monitor both audit
tables and the application error log.

### 🛡️ Production Security Checklist

#### Network Security
1. **🔐 HTTPS Enforcement**:
   - Force HTTPS redirects for all traffic
   - Use valid SSL certificates (Let's Encrypt recommended)
   - Implement HSTS with appropriate max-age
   - Disable weak cipher suites and protocols

2. **🌐 Firewall Configuration**:
   ```bash
   # UFW example for Ubuntu
   sudo ufw allow 22/tcp    # SSH
   sudo ufw allow 80/tcp    # HTTP (redirect only)
   sudo ufw allow 443/tcp   # HTTPS
   sudo ufw enable
   ```

3. **🚫 Access Restrictions**:
   - Limit admin access to specific IP ranges
   - Use VPN for administrative access
   - Implement fail2ban for intrusion prevention

#### Application Security
1. **🔑 Authentication Security**:
   - Enforce complex password policies
   - Implement account lockout mechanisms
   - Use secure session management
   - Enable CSRF protection on all forms

2. **🛡️ Input Validation**:
   - Server-side validation for all inputs
   - SQL injection prevention with prepared statements
   - XSS protection with context-aware output encoding
   - File upload restrictions and validation

3. **🔒 Data Protection**:
   - Encrypt sensitive data at rest
   - Use secure communication channels
   - Implement proper error handling (no information disclosure)
   - Regular security audits and penetration testing

#### Database Security
1. **👤 User Privileges**:
   ```sql
   -- Include privileges required for schema setup and application migrations
   CREATE USER 'inventory_app'@'localhost' IDENTIFIED BY 'strong_password';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX ON it_inventory.* TO 'inventory_app'@'localhost';
   FLUSH PRIVILEGES;
   ```

2. **🔐 Connection Security**:
   - Use SSL/TLS for database connections
   - Implement connection pooling with limits
   - Monitor database access logs
   - Regular database backups with encryption

#### Server Hardening
1. **🖥️ Operating System**:
   - Keep OS and packages updated
   - Disable unnecessary services
   - Use intrusion detection systems (IDS)
   - Implement log monitoring and alerting

2. **⚙️ PHP Configuration**:
   ```ini
   # php.ini security settings
   expose_php = Off
   display_errors = Off
   log_errors = On
   error_log = /var/log/php_errors.log
   allow_url_fopen = Off
   allow_url_include = Off
   session.cookie_httponly = On
   session.cookie_secure = On
   session.use_strict_mode = On
   ```

### 🔍 Security Headers Implementation
The application defaults are configured in `setSecurityHeaders()` in `includes/functions.php`. They include content-type and frame protections, HSTS, a Content Security Policy, Referrer-Policy, and Permissions-Policy. Review the defaults for your deployment and configure HTTP-to-HTTPS redirects at the web server.

### 🚨 Incident Response Plan
1. **Detection**: Monitor logs for suspicious activity
2. **Containment**: Isolate affected systems
3. **Investigation**: Analyze breach scope and impact
4. **Recovery**: Restore from clean backups
5. **Lessons Learned**: Update security measures

### 🔄 Regular Security Maintenance
```bash
# Weekly security tasks
- Review access logs for anomalies
- Check for failed login attempts
- Verify backup integrity
- Update security patches

# Monthly security tasks
- Review user accounts and permissions
- Update password policies
- Conduct security awareness training
- Perform vulnerability scans

# Quarterly security tasks
- Full security audit
- Penetration testing
- Disaster recovery testing
- Security policy review
```

## Troubleshooting Guide

### 🚨 Common Issues and Solutions

#### 🗄️ Database Connection Issues

**Symptom**: "Connection failed" or "Database error" messages

**Diagnostic Steps**:
```bash
# 1. Test database connectivity
mysql -u inventory_user -p -h localhost it_inventory

# 2. Check MySQL/MariaDB status
sudo systemctl status mysql
sudo systemctl status mariadb

# 3. Verify database credentials
grep -n "DB_" config/database.php

# 4. Check error logs
sudo tail -f /var/log/mysql/error.log
sudo tail -f /var/log/apache2/error.log
```

**Common Solutions**:
1. **Incorrect Credentials**: Update `config/database.php` with correct information
2. **Database Service Down**: Restart MySQL/MariaDB service
3. **User Permissions**: Re-grant database privileges
4. **Network Issues**: Check firewall rules and port 3306

#### 🔐 Authentication and Login Problems

**Symptom**: Cannot login, "Invalid credentials", or account lockout messages

**Diagnostic Steps**:
```sql
-- Check user status in database
SELECT username, is_active, failed_login_attempts, locked_until
FROM users
WHERE username = 'problem_user';

-- Check recent login attempts
SELECT * FROM audit_log
WHERE table_name = 'users' AND action = 'login_failed'
ORDER BY timestamp DESC LIMIT 10;
```

**Solutions**:
1. **Account Locked**: Wait for lockout duration or manually unlock:
   ```sql
   UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE username = 'username';
   ```
2. **LDAP Issues**: Test LDAP connectivity:
   ```bash
   ldapsearch -x -H ldap://your-domain-controller -b "dc=yourdomain,dc=com" "(uid=testuser)"
   ```
3. **Password Reset**: An administrator can use the reset-password action in User Management

#### 📊 CSV Import Failures

**Symptom**: Import process fails with errors or partial data

**Diagnostic Steps**:
1. **Check File Format**:
   ```bash
   # Check file encoding
   file -i your_file.csv
   
   # Check CSV structure
   head -n 5 your_file.csv
   ```
2. **Validate CSV Content**:
   ```bash
   # Check for special characters
   grep -n $'\t' your_file.csv  # Look for tabs
   grep -n $'\r' your_file.csv  # Look for Windows line endings
   ```

**Common Issues and Fixes**:
1. **Wrong Date Format**: Convert dates to YYYY-MM-DD format
2. **Duplicate Numbers**: Check for existing serial/property numbers
3. **Invalid Characters**: Remove special characters or encode properly
4. **File Too Large**: Split large files into smaller chunks (< 10MB)

#### 📁 File Upload Problems

**Symptom**: Cannot upload files, "File too large", or upload errors

**Diagnostic Steps**:
```bash
# Check PHP upload settings
php -i | grep -E "upload_max_filesize|post_max_size|max_file_uploads"

# Check available temporary storage
df -h /tmp

# Monitor the application error log (Apache example)
sudo tail -f /var/log/apache2/it-inventory-error.log | grep -i upload
```

**Solutions**:
1. **Increase Upload Limits**: Update PHP configuration
2. **Fix Permissions**: Set proper ownership and permissions
3. **Check Disk Space**: Ensure sufficient storage available
4. **MIME Type Issues**: Verify file type detection is working

### 🐛 Debug Mode and Logging

#### Enable Development Debugging
Configure PHP to log errors and show them only in a local development environment. The application does not define `DEBUG_MODE` or `DB_DEBUG` switches.

#### Application Logging
```bash
# View application logs
sudo tail -f /var/log/apache2/error.log
sudo tail -f /var/log/nginx/error.log
sudo tail -f /var/log/php_errors.log

# Database query logging (if enabled)
sudo tail -f /var/log/mysql/general.log
```

#### Performance Debugging
```sql
-- Check slow queries
SELECT * FROM mysql.slow_log ORDER BY start_time DESC LIMIT 10;

-- Check table sizes and optimization needs
SELECT table_name,
       ROUND(((data_length + index_length) / 1024 / 1024), 2) AS 'Size (MB)',
       table_rows
FROM information_schema.tables
WHERE table_schema = 'it_inventory'
ORDER BY (data_length + index_length) DESC;
```

### Getting Help

#### System Information Collection
Before requesting help, collect this information:
```bash
# System information
php -v
mysql --version
apache2 -v  # or nginx -v
uname -a

# Application information
grep "APP_VERSION" config/database.php
ls -la config/
ls -la includes/

# Recent errors
sudo tail -n 50 /var/log/apache2/error.log
sudo tail -n 50 /var/log/mysql/error.log
```

For bugs and feature requests, use the [GitHub Issues](https://github.com/mwilliamsr2019/ITInventory/issues) page. Do not include credentials or sensitive inventory data.

## Performance Notes

The application does not include an application-level cache or a background export service. Use the database and PHP settings appropriate to your deployment, and measure performance before adding tuning or caching.

## Contributing

### Development and Testing
```bash
git clone https://github.com/mwilliamsr2019/ITInventory.git
cd ITInventory
cp .env.example .env
# Set local database passwords in .env.
docker compose up --build -d
docker compose exec -T app php validate.php
docker compose exec -T app php test.php
```

### Contribution Workflow
1. Fork the repository and create a feature branch.
2. Make focused changes and update relevant documentation.
3. Run the validation and functionality checks above.
4. Push your branch and open a pull request.

## License

This project is licensed under the MIT License. The license text is included below.

```
MIT License

Copyright (c) 2023 IT Inventory Management System

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## Support

Report bugs and request features through the [GitHub Issues](https://github.com/mwilliamsr2019/ITInventory/issues) page. Do not include credentials or sensitive inventory data in issues.

## Versioning

The application currently defines `APP_VERSION` as `1.0.0` in `config/database.php`. Release notes and a roadmap are not maintained in this README; use the repository history for change details.

## Important Notes

### 🔒 Security Disclaimer
This system handles sensitive IT asset information. Always:
- Use strong, unique passwords
- Keep software updated
- Implement proper network security
- Regular security audits
- Compliance with relevant regulations (GDPR, HIPAA, etc.)

### 🧪 Testing Recommendation
**Always test in a development environment before deploying to production.** Use sample data that doesn't contain sensitive information.

### Compliance
The application provides inventory tracking and audit logs, but does not itself certify or guarantee compliance with any regulation. Review applicable requirements with your organization.

---

Repository: [mwilliamsr2019/ITInventory](https://github.com/mwilliamsr2019/ITInventory).

---
*Last updated: December 20, 2026*

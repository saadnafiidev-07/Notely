# Notely

![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-4479a1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)

A clean, private note-taking web app built with plain HTML, CSS, JavaScript, PHP and MySQL. No frameworks, no build step.

![Notely landing page](screenshots/landing-light.png)

## Features

- Landing page with Log in and Sign up in the navigation
- Account system: register, log in, log out, change name, change password, delete account (removes all data from the database)
- Dashboard with stats, category filters, sorting and search (`Ctrl/Cmd + K`)
- Notes: create, edit, pin, favorite, archive, move to trash, restore
- Rich text editor with bold, italic, underline, lists, alignment, links, tags and auto-save
- Color-coded categories (9 colors)
- Light and dark mode, saved per account
- Responsive layout for desktop, tablet and mobile

## Screenshots

### Landing page

| Light | Dark |
| --- | --- |
| ![Landing page, light](screenshots/landing-light.png) | ![Landing page, dark](screenshots/landing-dark.png) |

### Dashboard

| Light | Dark |
| --- | --- |
| ![Dashboard, light](screenshots/dashboard-light.png) | ![Dashboard, dark](screenshots/dashboard-dark.png) |

### Sign up

![Sign up page](screenshots/signup.png)

## Requirements

- PHP 8.1 or newer with `pdo_mysql`, `dom` and `mbstring`
- MySQL 5.7+ or MariaDB 10.3+
- Apache, Nginx, or the PHP built-in server

## Getting started

```bash
git clone https://github.com/your-username/notely.git
cd notely
```

1. Import `database.sql` with phpMyAdmin (or `mysql -u root -p < database.sql`).
2. Copy `php/config.example.php` to `php/config.php` and set your database credentials.
3. Put the folder in your web root (XAMPP: `htdocs/notely`) and open `http://localhost/notely/`.

To run it with the PHP built-in server instead:

```bash
php -S localhost:8000
```

## Project structure

```
notely/
├── index.html            landing page
├── database.sql
├── css/
│   ├── style.css         main styles, light/dark themes, animations
│   └── responsive.css    responsive rules
├── js/
│   ├── app.js            menus, dialogs, notifications, theme, note actions
│   ├── editor.js         editor toolbar and auto-save
│   ├── landing.js        landing page script
│   └── theme.js          applies the saved theme before first paint
├── img/
├── screenshots/
└── php/
    ├── login.php
    ├── register.php
    ├── logout.php
    ├── dashboard.php     notes list, search, filters
    ├── note.php          note editor
    ├── settings.php      profile, password, appearance, categories, delete account
    ├── api.php           JSON endpoint used by the JavaScript
    ├── config.example.php  configuration template (copy to config.php)
    └── inc/              shared code: bootstrap, layout, sanitizer, icons
```

## Security

- PDO prepared statements for every query
- Passwords hashed with `password_hash()`
- Login rate limiting (5 failed attempts per 15 minutes)
- CSRF token on every form and API request
- HttpOnly and SameSite session cookie, new session id on login
- Escaped output, allow-list HTML sanitizer for notes, Content-Security-Policy header
- Current password required to change the password or delete the account

For production use HTTPS, a dedicated MySQL user instead of `root`, and keep `display_errors` off.
Never commit `php/config.php`; it is listed in `.gitignore`.

## Customization

- App name and timezone: `php/config.php`
- Colors: CSS variables at the top of `css/style.css`

## License

Released under the [MIT License](LICENSE).

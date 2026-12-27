# Dan Chautari  Sahayogko Chautari, Aashako Yatra

Dan Chautari ("The Platform of Help, The Journey of Hope") is a premium, fully modular PHP-based web application. It connects compassionate donors with ground-level community service volunteers and verified fundraising campaigns across Nepal.

## What you can do

- Join as a donor or a recipient.
- Sign up as a volunteer if you'd like to lend a hand.
- Donate items such as school supplies, clothes or furniture. Only items are accepted.
- Request the donated items you need.
- As an admin, manage users and donations and read the latest messages on the dashboard.

## Running it locally

You'll need PHP and MySQL. XAMPP gives you both.

1. Start MySQL from the XAMPP control panel.

2. Check the connection settings in `includes/db.php`. These are the defaults:

   ```php
   $db_host = 'localhost';
   $db_name = 'dan_chautari';
   $db_user = 'root';
   $db_pass = '';
   ```

3. From the project folder, run the migration:

   ```bash
   php database/migration.php
   ```

4. Start the server:

   ```bash
   php -S localhost:8000
   ```

5. Open http://localhost:8000 in your browser.

## Test accounts

For local testing only.

| Role  | Email                 | Password |
|-------|-----------------------|----------|
| Admin | admin@danchautari.org | admin123 |
| User  | user@danchautari.org  | user123  |
## Project layout

```

admin/      Admin login, dashboard, user and donation management

assets/     CSS, JavaScript and images

auth/       Login, signup and logout

database/   SQL schema and sample data

includes/   Config, database connection, header and footer

pages/      Home, about, services, donate, contact and profile

index.php   Redirects to the home page

<<<<<<< Updated upstream
```
=======
```
>>>>>>> Stashed changes

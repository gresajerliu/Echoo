# Echoo — Used Textbook Marketplace

Echoo is a responsive frontend prototype for a student textbook marketplace. It uses HTML in `index.php`, Bootstrap 5, Bootstrap Icons, custom CSS, vanilla JavaScript, sample catalog data, and browser storage.

**This is frontend only.** Demo registrations, listings, favorites, profile edits, reports, and messages stay in the current browser’s `localStorage`. There is no server account, database, payment flow, email service, or API connection.

## Run the demo

1. Put the project folder in `C:\xampp\htdocs\Echoo`.
2. Start Apache in the XAMPP Control Panel. MySQL is not needed.
3. Open `http://localhost/Echoo/`.

You can also serve the folder with another local static web server. The page imports JavaScript modules, so do not open `index.php` as a `file://` URL. Bootstrap, icons, and fonts load from CDNs, which need an internet connection.

## Demo accounts

Open **Log in** and choose one of the demo buttons, or use:

- Buyer: `leon@student.echoo`
- Seller: `arta@student.echoo`
- Admin: `admin@echoo.test`
- Password for each: `echoo123`

These demo credentials and profile data are public sample data, not secure accounts. New registrations are also saved only in this browser.

## What you can try

- Search the sample catalog by title, author, ISBN, university, subject, or course. Filter by subject, price, condition, university, and program, and sort the results.
- Choose Buyer or Seller during registration. Switch between the buyer and seller demo experiences from their dashboards.
- Save and remove favorites, open book details, and use the sample chat to contact sellers.
- As a seller, add or edit a listing, preview and upload up to four images, change listing status, or delete a book.
- Update profile details and explore the admin charts, sample user and listing tables, report flow, and subject management.
- Use the mobile menu and responsive dashboards on smaller screens.

## Files

- `index.php` — static app shell (no PHP backend logic)
- `assets/js/data.js` — sample students, listings, categories, and conversations
- `assets/js/store.js` — browser-only localStorage state
- `assets/js/views.js` — shared page and component templates
- `assets/js/main.js` — hash navigation, form handling, and UI interactions
- `assets/css/style.css` — brand system and public pages
- `assets/css/buyer.css`, `seller.css`, `admin.css` — role dashboards

To clear demo changes, remove the `echoo.frontend.v1` and `echoo.remembered` entries from browser local storage, then reload the page.

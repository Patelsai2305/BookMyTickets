BOOKMYTICKET - TOPIC CODE TEXT FILES

Each .txt file is an organized plain-text export of current source files, with source paths included above each section. These are reference copies; edit the original .php, .js, and .sql files for application changes.

Files:
- login.txt: login page source; Firebase Authentication + PHP session bridge, no MySQL password login.
- register.txt: registration page source; Firebase Authentication + Firestore profile, no MySQL registration INSERT.
- search.txt: movie search page and TMDB client; search is not currently implemented through MySQL. The TMDB API key is redacted from this export.
- crud.txt: admin movie CRUD and SQL mirror editor. The movie page writes to Firestore; SQL mirror changes are queued for sync.
- session.txt: current PHP session endpoint, configuration, and browser bridge.
- cookies.txt: current cookie-consent code, policy, helper, and banner CSS.
- session-cookie-demo.txt: attached legacy demo saved as plain text for reference only. It is not used by the website; session.txt contains the production session implementation.
- sql-sync.txt: MySQL schema, PDO connection helper, local sync launcher, and SQL dashboard.

The current SQL database mirrors selected Firebase data. SQL does not currently replace Firebase for login, registration, movie catalogue CRUD, booking authorization, or seat locking. No passwords, local SQL config, or Firebase service-account secrets were exported.
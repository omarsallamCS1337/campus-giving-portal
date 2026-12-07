Campus Giving and Events Portal 
Author: Omar Sallam
This will be a secure web portal that will be specifically built for university departments to launch and manage fundraising campaigns, while also verifying donor contributions, and it can also coordinate alumni/campus event RSVPs with rather strict role and department based access control

Key features included:
Role and Department-Based Authentication: Secure login and registration using hashed passwords and PHP sessions. Department admins (e.g., History, Athletics) are isolated to their own department's campaigns and events.
Campaign Browser & Search: Public-facing campaign hub featuring keyword/department search and dynamic progress bars tracking real-time progress toward funding goals.
Verified Donation System: Requires users to be logged in before donating (preventing unverified/invalid submissions), validates card inputs via Luhn algorithm checks, and calculates totals directly from verified database transactions.
Alumni & Campus Event Registration: Displays formal, sporting, and alumni-exclusive events with server-side capacity enforcement to prevent overbooking
Department Admin Dashboard: Allows authorized department staff to create/hide campaigns, schedule events, monitor verified donation totals, and export event RSVP rosters

Tech stack
Frontend: html, css, javascript
backend: php
database: mysql through xampp/phpmyadmin
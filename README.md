# Complaint Management System

A PHP-based internal helpdesk and complaint tracking system with role-based access control, departmental routing, automated email notifications, and multi-location support.

## Features

- **Ticket Submission** — Staff submit complaints with priority, department, sub-department, and file attachments
- **Departmental Routing** — Tickets automatically routed to the relevant department and sub-department
- **Role-Based Access Control** — Three roles: Admin, Staff, and Engineer with separate dashboards and permissions
- **Automated Email Notifications** — Email alerts sent on ticket creation, reply, and status changes via PHPMailer
- **Ticket Lifecycle Management** — Open → In Progress → Closed with full reply thread and audit trail
- **Multi-location Support** — Manage complaints across multiple office branches from a single system
- **Engineer Assignment** — Assign tickets to engineers; engineers see only their assigned tickets
- **Admin Dashboard** — Full overview of all tickets, users, departments, and statistics
- **User Management** — Import/export users, manage roles and department assignments
- **Attachment Support** — Upload and view file attachments on tickets and replies
- **Notifications Panel** — In-app notification system for ticket updates

## Tech Stack

| Layer      | Technology                         |
|------------|------------------------------------|
| Backend    | PHP (procedural)                   |
| Database   | MySQL                              |
| Email      | PHPMailer via Composer             |
| PDF Export | mPDF via Composer                  |
| Frontend   | HTML, CSS (Odoo-style), Bootstrap, JavaScript |

## Project Structure

```
complainticket/
├── index.php                  # Entry point / redirect
├── login.php                  # Login page
├── logout.php                 # Session destroy
├── db.php                     # DB connection (reads from env vars)
├── email_functions.php        # PHPMailer wrapper (reads SMTP from env vars)
├── layout.php                 # Shared page header/nav
├── layout_footer.php          # Shared page footer
├── nav.php                    # Navigation bar
│
├── admin_dashboard.php        # Admin overview dashboard
├── create_ticket.php          # Submit new complaint ticket
├── open_ticket.php            # View & reply to a ticket (admin/staff)
├── open_ticket2.php           # Alternate ticket view
├── view_ticket.php            # Read-only ticket view
├── update_ticket_status.php   # AJAX status update handler
├── get_ticket_counts.php      # AJAX dashboard counter
├── reverse_ticket.php         # Reopen a closed ticket
│
├── engineer_tickets.php       # Engineer: own assigned tickets
├── engineer_all_tickets.php   # Engineer: all tickets view
├── engineer_view_ticket.php   # Engineer: ticket detail
│
├── my_tickets.php             # Staff: tickets they submitted
├── complains.php              # All complaints list
│
├── users.php                  # User list (admin)
├── edit_user.php              # Edit user details
├── import_users.php           # Bulk user import
├── export_users.php           # Export user list
├── search_users.php           # AJAX user search
├── profile.php                # User profile page
│
├── departments.php            # Department management
├── dprt.php                   # Department detail
├── subdepartments_api.php     # AJAX: fetch sub-departments
│
├── projects.php               # Project tracking list
├── view_project.php           # Project detail
├── edit_project.php           # Edit project
├── view_task.php              # Task detail
├── edit_task.php              # Edit task
│
├── notifications.php          # In-app notifications
├── complain_emailconf.php     # Email configuration page
├── send_email_async.php       # Async email dispatcher
├── send_email_background.php  # Background email sender
│
├── view_attachment.php        # Serve uploaded attachments
├── upload_helper.php          # File upload utility
├── setup_schema.php           # DB schema auto-setup on first run
├── acccess_control.php        # (sic) RBAC middleware
│
├── assets/
│   └── odoo.css               # Main stylesheet
├── uploads/                   # Uploaded attachments (git-ignored)
│   └── .gitkeep
├── .env.example               # Environment variable template
├── .gitignore
└── database/
    └── ticket_system.sql      # Schema + generic seed data
```

## Setup Instructions

### 1. Clone the repository
```bash
git clone https://github.com/AQSASYED987/complaint-management-system.git
cd complaint-management-system
```

### 2. Install PHP dependencies
```bash
composer install
```

### 3. Configure environment variables
```bash
cp .env.example .env
```
Open `.env` and fill in your database and SMTP credentials.

### 4. Import the database
Open phpMyAdmin and import:
```
ticket_system.sql
```
Or via MySQL CLI:
```bash
mysql -u root -p ticket_system < ticket_system.sql
```

### 5. Run locally
Place the folder in your XAMPP `htdocs` directory, start Apache + MySQL from the XAMPP Control Panel, then open:

```
http://localhost/complaint-management-system/
```

## Demo Credentials

| Role     | Email              | Password  |
|----------|--------------------|-----------|
| Admin    | admin@demo.com     | admin123  |
| Staff    | staff1@demo.com    | staff123  |
| Engineer | eng1@demo.com      | eng123    |

> **Note:** These are demo credentials for local testing only. Change all passwords before any production deployment.

## Developer

**Aqsa Syed** — [github.com/AQSASYED987](https://github.com/AQSASYED987) · [linkedin.com/in/aqsa-syed2004](https://www.linkedin.com/in/aqsa-syed2004)

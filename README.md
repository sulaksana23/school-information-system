# School Information System

English | [Bahasa Indonesia](README.id.md)

![Laravel 13](https://img.shields.io/badge/Laravel-13-ff2d20?logo=laravel&logoColor=white) ![React 19](https://img.shields.io/badge/React-19-087ea4?logo=react&logoColor=white) ![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178c6?logo=typescript&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-003545?logo=mariadb&logoColor=white) ![License: MIT](https://img.shields.io/badge/License-MIT-16a34a)

One application for many schools: students, teachers, timetables, attendance, grades and report cards. Each school's data stays separate.

It is a working MVP. Agree on school policies such as enrolment and ID number formats before using it with real data.

![System architecture, labelled in Indonesian](docs/diagrams/architecture.svg)

## Features

- **School records:** students, teachers, classes, subjects and academic years, with CSV import and export for students
- **Timetables:** lessons that clash for a class or a teacher are rejected
- **Attendance:** daily records and monthly summaries per class
- **Grades:** scores per assessment, an optional lock after a set number of days, and printable report cards
- **Student portal:** a read-only view of attendance, average grades and timetable
- **Members:** email invitations and a separate role in each school
- **Audit log:** changes to grades, attendance and school records, with before and after values
- **Languages:** Indonesian, English, Arabic, French and Chinese; translation is still in progress

## Roles

| Role | Access |
| --- | --- |
| `admin` | Everything in the school, including members |
| `staff` | School records, timetables, attendance, grades and reports |
| `teacher` | Attendance and grades for assigned classes and subjects |
| `guardian` | Read-only portal for the linked student |

## Quick start

You need Docker Compose v2.20 or newer, and free ports 8081, 5174 and 3308. You can change the ports in `.env`.

```bash
git clone https://github.com/sulaksana23/school-information-system.git
cd school-information-system
cp .env.example .env
./docker.sh up
./docker.sh composer install
./docker.sh artisan key:generate
./docker.sh artisan migrate
./docker.sh npm install
./docker.sh npm run build
```

Open `http://localhost:8081` and register an account. Registering doesn't give access to a school, so create one and make yourself its admin:

```bash
docker exec sistem-informasi-sekolah-app php artisan school:create-school "My School" \
  --member-email=you@example.test
```

## How school data stays separate

- Every school table has a `school_id`, and models are limited to the active school.
- Without a valid school membership, queries return no rows and every permission check fails.
- Roles are never accepted from a public form.
- Tests check that one school can't reach another school's data.

## Tests

```bash
docker exec sistem-informasi-sekolah-app php artisan test
docker exec sistem-informasi-sekolah-node npx tsc --noEmit
```

## Documentation

These documents are in Indonesian:

- [Full guide](README.id.md): diagrams, commands, backups and security
- [Product requirements](docs/requirements/PRD-Sistem-Informasi-Sekolah.md)
- [Coding and design standards](docs/standard/README.md)

## License

[MIT](LICENSE)

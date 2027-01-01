# School Information System

English | [Bahasa Indonesia](README.id.md)

![Laravel 13](https://img.shields.io/badge/Laravel-13-ff2d20?logo=laravel&logoColor=white) ![React 19](https://img.shields.io/badge/React-19-087ea4?logo=react&logoColor=white) ![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178c6?logo=typescript&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-003545?logo=mariadb&logoColor=white) ![License: MIT](https://img.shields.io/badge/License-MIT-16a34a)

One application for many schools, from primary school to university: students, teachers, timetables, attendance, grades, report cards, fees and admissions. Each school's data stays separate.

It is a working MVP. Agree on school policies such as enrolment and ID number formats before using it with real data.

![School dashboard with student, teacher, class and attendance totals](docs/screenshots/dashboard.png)

| Timetable | Grades |
| --- | --- |
| ![Weekly timetable](docs/screenshots/timetable.png) | ![Entering scores for one assessment](docs/screenshots/grades.png) |
| **Report card** | **Student portal** |
| ![Report card ready to print on A4](docs/screenshots/report-card.png) | ![Portal for a student or guardian](docs/screenshots/portal.png) |
| **Report cards for a class** | **University study result** |
| ![Class list with averages, ranks and publishing status](docs/screenshots/report-cards.png) | ![Study result with credits, letter grades and GPA](docs/screenshots/study-result.png) |
| **Fees and payments** | **Admissions** |
| ![Invoices with amounts, balances and payment status](docs/screenshots/invoices.png) | ![Admission periods and applicants](docs/screenshots/admissions.png) |
| **Announcements** | **Changes to locked grades** |
| ![Announcements with their audience and dates](docs/screenshots/announcements.png) | ![Grade change requests with old and new scores](docs/screenshots/grade-corrections.png) |
| **Moving up a class** | **University course selection** |
| ![A whole class being moved to the next year](docs/screenshots/promotions.png) | ![Course selections waiting for approval](docs/screenshots/course-selection.png) |

The screenshots show the fictional demo schools from the quick start below. The interface is mostly in Indonesian.

## Features

- **School records:** students, teachers, classes, subjects and academic years, with Excel or CSV import and export for students
- **Timetables:** lessons that clash for a class or a teacher are rejected
- **Attendance:** daily records and monthly summaries per class
- **Grades:** scores per assessment and semester, with optional weights per subject (assignments, practice, midterm, final) and an optional lock after a set number of days. To change a locked grade, a teacher sends a request with a reason, and the school approves or rejects it
- **Report cards:** filled in by the homeroom teacher, printed on A4 per student or for a whole class, and published to the portal when ready. A published report card is locked until it's withdrawn, and the list shows when its grades have changed since
- **School levels:** kindergarten to vocational school, with a passing score per subject
- **Universities:** credits, letter grades, semester and cumulative GPA, study results and transcripts
- **Course selection (KRS):** university students choose courses within a credit limit, and their adviser approves or returns the plan
- **Moving up a class:** place a whole class in the next academic year, or mark students as graduated
- **Fees:** one-off or monthly invoices for a class or the whole school, part payments, printed receipts and arrears
- **Admissions:** a public form at `/ppdb` that opens and closes on set dates, status checks by registration number, and one step to turn an accepted applicant into a student
- **Announcements:** for everyone, staff only, or students and guardians only, shown on the dashboard and portal between the dates you choose
- **School logo:** shown on report cards, receipts and the public page
- **Student portal:** attendance, grades, timetable, published report cards, announcements, invoices and receipts
- **Members:** email invitations and a separate role in each school
- **Audit log:** changes to grades, attendance and school records, with before and after values
- **Languages:** the pages are in Indonesian; the account menu is also available in English, Arabic, French and Chinese

## Roles

| Role | Access |
| --- | --- |
| `admin` | Everything in the school, including members |
| `staff` | School records, timetables, attendance, grades, reports, fees and admissions |
| `teacher` | Attendance and grades for assigned classes and subjects, and report cards for their homeroom class |
| `guardian` | Portal for the linked student; university students also fill in their course selection there |

## Quick start

You need Docker Compose v2.20 or newer, and free ports 8081, 5174 and 3308. You can change the ports in `.env`.

```bash
git clone https://github.com/sulaksana23/school-information-system.git
cd school-information-system
cp .env.example .env
```

Set `DB_PASSWORD` in `.env` to a password of your own; the containers won't start without one. If `id -u` doesn't print `1000`, set `UID` and `GID` too. Then:

```bash
./docker.sh up
./docker.sh artisan key:generate
./docker.sh artisan school:demo
```

The first start takes a few minutes: it builds the images, installs the packages and creates the tables. Follow it with `./docker.sh logs app`.

`school:demo` creates a fictional school with 36 students with attendance, grades, invoices and applicants, then prints a sign-in for each role. Open `http://localhost:8081` and use one of them. The default is a junior high school; add `--level=sd`, `--level=sma` or `--level=pt` for a primary school, high school or university.

## Printing report cards

1. In **Profil Sekolah**, set the school level, city and head teacher.
2. Enter scores in **Input Nilai** and choose the semester.
3. In **Rapor**, open a student to add notes, then print one student or the whole class. To get a PDF, choose "Save as PDF" in the print dialog.
4. Choose **Terbitkan** to show the report cards in the portal.

The default passing score and the university letter grades are in `config/school.php`. Final grades are a plain average of the semester's assessments unless the subject has weights. University students without an approved course selection take the courses set for their class.

To start with an empty school instead, register an account and make yourself its admin:

```bash
./docker.sh artisan school:create-school "My School" --member-email=you@example.test
```

## Running it on a server

```bash
git pull
./deploy.sh
```

On the first run the script asks for the database, ports, public address and SMTP account. Every run then:

1. switches the app to production settings
2. restarts it with the new code
3. backs up the database and applicants' documents
4. applies new migrations

Backups also run daily at 02:00 into `storage/backups`; copy them to another machine. Invitation, password and admission emails need the SMTP account. Put HTTPS in front of the app with your own reverse proxy.

Not included: online payments. Staff record payments by hand.

## How school data stays separate

![System architecture, labelled in Indonesian](docs/diagrams/architecture.svg)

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

[MIT](LICENSE). The interface components from ReUI and shadcn/ui are also MIT; see [third-party licences](THIRD_PARTY_LICENSES.md).

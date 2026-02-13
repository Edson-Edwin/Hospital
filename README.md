# Hospital Administration System

A full-stack Hospital Administration System using **React** frontend and **PHP + MySQL** backend with JWT authentication, role-based access, appointment management, prescriptions, and billing.

## Tech Stack

- Frontend: React (functional components), React Router, Axios, Bootstrap
- Backend: PHP REST API (vanilla router), PDO
- Database: MySQL
- Authentication: JWT (HS256), bcrypt password hashing

## Project Structure

- `backend/public/index.php` - API entry point and router
- `backend/config/*` - app/database/JWT configuration
- `backend/middleware/auth.php` - JWT auth middleware
- `backend/sql/schema.sql` - schema + keys + indexes
- `frontend/src/*` - React app pages, auth context, protected routes

## Database Schema

Load SQL from `backend/sql/schema.sql`.

### ER Diagram (text)

```text
users (1) ---- (0..1) patients
users (1) ---- (0..1) doctors
patients (1) -< appointments >- (1) doctors
appointments (1) ---- (0..1) prescriptions
patients (1) ---- (0..n) bills
```

## Backend Setup (XAMPP/LAMP/WAMP)

1. Copy `backend` into your web root (`htdocs` for XAMPP).
2. Create DB and tables:
   ```bash
   mysql -u root -p < backend/sql/schema.sql
   ```
3. Update DB credentials and JWT secret in `backend/config/config.php`.
4. Ensure Apache `mod_rewrite` is enabled and `.htaccess` is honored.
5. API base URL:
   - `http://localhost/Hospital/backend/public`

## Frontend Setup

1. Install dependencies:
   ```bash
   cd frontend
   npm install
   ```
2. Set API URL (optional):
   ```bash
   echo "REACT_APP_API_URL=http://localhost/Hospital/backend/public" > .env
   ```
3. Run:
   ```bash
   npm start
   ```

## API Endpoints

### Auth
- `POST /api/auth/register`
- `POST /api/auth/login`

Example login request:
```json
{ "email": "admin@hospital.com", "password": "secret123" }
```

Example login response:
```json
{
  "token": "<jwt>",
  "user": { "id": 1, "name": "Admin", "email": "admin@hospital.com", "role": "admin" }
}
```

### Patients
- `GET /api/patients?search=&page=1&limit=10`
- `POST /api/patients`
- `PUT /api/patients/{id}`
- `DELETE /api/patients/{id}`

### Doctors
- `GET /api/doctors?search=&page=1&limit=10`
- `POST /api/doctors`
- `PUT /api/doctors/{id}`
- `DELETE /api/doctors/{id}`

### Appointments
- `GET /api/appointments?search=&page=1&limit=10`
- `POST /api/appointments`
- `PUT /api/appointments/{id}`
- `PUT /api/appointments/{id}/status`
- `DELETE /api/appointments/{id}`

### Prescriptions
- `GET /api/prescriptions?page=1&limit=10`
- `POST /api/prescriptions`
- `PUT /api/prescriptions/{id}`
- `DELETE /api/prescriptions/{id}`

### Billing
- `GET /api/bills?page=1&limit=10`
- `POST /api/bills`
- `PUT /api/bills/{id}`
- `DELETE /api/bills/{id}`
- `GET /api/bills/{id}/invoice`

All protected routes require:

```http
Authorization: Bearer <jwt>
```

## UI Navigation Guide

- `/login` - login for all roles
- `/admin` - manage doctors, patients, appointments, billing
- `/doctor` - review appointments and create prescriptions
- `/patient` - book appointments, view appointments and bills

## Validation & Security Implemented

- Frontend form-level required field validation
- API-level required field validation and role checks
- Bcrypt password hashing (`password_hash`, `password_verify`)
- JWT issuance and validation with expiry
- CORS allowlist configuration
- Prepared SQL statements via PDO

## Deployment

### Backend on Shared Hosting
1. Upload `backend` directory.
2. Point domain/subfolder to `backend/public`.
3. Create MySQL DB and import `schema.sql`.
4. Set production DB credentials and JWT secret.

### Frontend on Netlify / Vercel
1. Push repo to Git provider.
2. Build command: `npm run build`
3. Publish directory: `build`
4. Environment variable: `REACT_APP_API_URL=https://your-api-host`


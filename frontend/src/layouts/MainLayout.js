import { Link, Outlet } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export default function MainLayout() {
  const { user, logout } = useAuth();

  return (
    <div className="container py-4">
      <nav className="navbar navbar-expand-lg bg-body-tertiary mb-4 px-3 rounded">
        <span className="navbar-brand">Hospital System</span>
        <div className="navbar-nav me-auto">
          {user?.role === 'admin' && <Link className="nav-link" to="/admin">Admin</Link>}
          {user?.role === 'doctor' && <Link className="nav-link" to="/doctor">Doctor</Link>}
          {user?.role === 'patient' && <Link className="nav-link" to="/patient">Patient</Link>}
        </div>
        <button className="btn btn-outline-danger" onClick={logout}>Logout</button>
      </nav>
      <Outlet />
    </div>
  );
}

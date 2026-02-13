import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export default function LoginPage() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState({ email: '', password: '' });
  const [error, setError] = useState('');

  const submit = async (event) => {
    event.preventDefault();
    setError('');

    if (!form.email || !form.password) {
      setError('Email and password are required.');
      return;
    }

    try {
      await login(form.email, form.password);
      const user = JSON.parse(localStorage.getItem('user'));
      navigate(`/${user.role}`);
    } catch (e) {
      setError(e.response?.data?.message || 'Login failed.');
    }
  };

  return (
    <div className="container py-5" style={{ maxWidth: 500 }}>
      <h1 className="h3 mb-3">Login</h1>
      <form onSubmit={submit} className="card p-4 shadow-sm">
        <label className="form-label">Email</label>
        <input className="form-control mb-3" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
        <label className="form-label">Password</label>
        <input className="form-control mb-3" type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
        {error && <div className="alert alert-danger py-2">{error}</div>}
        <button className="btn btn-primary">Sign In</button>
      </form>
    </div>
  );
}

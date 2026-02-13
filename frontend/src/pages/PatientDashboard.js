import { useEffect, useState } from 'react';
import api from '../api/client';

export default function PatientDashboard() {
  const [appointments, setAppointments] = useState([]);
  const [doctors, setDoctors] = useState([]);
  const [bills, setBills] = useState([]);
  const [form, setForm] = useState({ patient_id: '', doctor_id: '', date: '', status: 'pending' });

  const load = async () => {
    const [a, d, b] = await Promise.all([
      api.get('/api/appointments', { params: { page: 1, limit: 10 } }),
      api.get('/api/doctors', { params: { page: 1, limit: 20 } }),
      api.get('/api/bills', { params: { page: 1, limit: 10 } }),
    ]);

    setAppointments(a.data.data);
    setDoctors(d.data.data);
    setBills(b.data.data);
  };

  useEffect(() => { load(); }, []);

  const book = async (event) => {
    event.preventDefault();
    if (!form.patient_id || !form.doctor_id || !form.date) return;
    await api.post('/api/appointments', form);
    setForm({ ...form, doctor_id: '', date: '' });
    load();
  };

  return (
    <div>
      <h2 className="mb-3">Patient Dashboard</h2>
      <form className="card p-3 mb-4" onSubmit={book}>
        <h5>Book Appointment</h5>
        <input className="form-control mb-2" placeholder="Your Patient ID" value={form.patient_id} onChange={(e) => setForm({ ...form, patient_id: e.target.value })} />
        <select className="form-select mb-2" value={form.doctor_id} onChange={(e) => setForm({ ...form, doctor_id: e.target.value })}>
          <option value="">Select Doctor</option>
          {doctors.map((d) => <option key={d.id} value={d.id}>{d.name} - {d.specialization}</option>)}
        </select>
        <input className="form-control mb-3" type="datetime-local" value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} />
        <button className="btn btn-primary">Book</button>
      </form>

      <h5>Your Appointments</h5>
      <ul className="list-group mb-4">{appointments.map((a) => <li className="list-group-item" key={a.id}>{a.doctor_name} on {a.date} ({a.status})</li>)}</ul>

      <h5>Your Bills</h5>
      <ul className="list-group">{bills.map((b) => <li className="list-group-item" key={b.id}>${b.amount} - {b.status}</li>)}</ul>
    </div>
  );
}

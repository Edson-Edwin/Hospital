import { useEffect, useState } from 'react';
import api from '../api/client';

export default function AdminDashboard() {
  const [doctors, setDoctors] = useState([]);
  const [patients, setPatients] = useState([]);
  const [appointments, setAppointments] = useState([]);
  const [bills, setBills] = useState([]);
  const [search, setSearch] = useState('');

  const load = async () => {
    const [d, p, a, b] = await Promise.all([
      api.get('/api/doctors', { params: { search, page: 1, limit: 5 } }),
      api.get('/api/patients', { params: { search, page: 1, limit: 5 } }),
      api.get('/api/appointments', { params: { search, page: 1, limit: 5 } }),
      api.get('/api/bills', { params: { page: 1, limit: 5 } }),
    ]);
    setDoctors(d.data.data);
    setPatients(p.data.data);
    setAppointments(a.data.data);
    setBills(b.data.data);
  };

  useEffect(() => {
    load();
  }, []);

  const generateBill = async (patientId) => {
    await api.post('/api/bills', { patient_id: patientId, amount: 250, status: 'pending' });
    load();
  };

  return (
    <div>
      <h2 className="mb-3">Admin Dashboard</h2>
      <input className="form-control mb-3" placeholder="Search doctors/patients/appointments" value={search} onChange={(e) => setSearch(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && load()} />

      <section className="mb-4">
        <h5>Doctors</h5>
        <ul className="list-group">{doctors.map((d) => <li className="list-group-item" key={d.id}>{d.name} - {d.specialization}</li>)}</ul>
      </section>

      <section className="mb-4">
        <h5>Patients</h5>
        <ul className="list-group">{patients.map((p) => <li className="list-group-item d-flex justify-content-between" key={p.id}><span>{p.name} - {p.phone}</span><button className="btn btn-sm btn-outline-primary" onClick={() => generateBill(p.id)}>Generate Bill</button></li>)}</ul>
      </section>

      <section className="mb-4">
        <h5>Appointments</h5>
        <ul className="list-group">{appointments.map((a) => <li className="list-group-item" key={a.id}>{a.patient_name} with {a.doctor_name} on {a.date} ({a.status})</li>)}</ul>
      </section>

      <section>
        <h5>Recent Bills</h5>
        <ul className="list-group">{bills.map((b) => <li className="list-group-item" key={b.id}>{b.patient_name} - ${b.amount} ({b.status})</li>)}</ul>
      </section>
    </div>
  );
}

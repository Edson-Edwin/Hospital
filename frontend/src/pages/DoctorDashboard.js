import { useEffect, useState } from 'react';
import api from '../api/client';

export default function DoctorDashboard() {
  const [appointments, setAppointments] = useState([]);
  const [diagnosis, setDiagnosis] = useState({ appointment_id: '', diagnosis: '', medicines: '' });

  const load = async () => {
    const { data } = await api.get('/api/appointments', { params: { page: 1, limit: 10 } });
    setAppointments(data.data);
  };

  useEffect(() => { load(); }, []);

  const savePrescription = async (event) => {
    event.preventDefault();
    if (!diagnosis.appointment_id || !diagnosis.diagnosis || !diagnosis.medicines) return;
    await api.post('/api/prescriptions', diagnosis);
    setDiagnosis({ appointment_id: '', diagnosis: '', medicines: '' });
  };

  const updateStatus = async (id, status) => {
    await api.put(`/api/appointments/${id}/status`, { status });
    load();
  };

  return (
    <div>
      <h2 className="mb-3">Doctor Dashboard</h2>
      <ul className="list-group mb-4">
        {appointments.map((a) => (
          <li className="list-group-item d-flex justify-content-between" key={a.id}>
            <span>{a.patient_name} - {a.date} ({a.status})</span>
            <button className="btn btn-sm btn-outline-success" onClick={() => updateStatus(a.id, 'completed')}>Mark Completed</button>
          </li>
        ))}
      </ul>

      <form className="card p-3" onSubmit={savePrescription}>
        <h5>Update Diagnosis</h5>
        <input className="form-control mb-2" placeholder="Appointment ID" value={diagnosis.appointment_id} onChange={(e) => setDiagnosis({ ...diagnosis, appointment_id: e.target.value })} />
        <textarea className="form-control mb-2" placeholder="Diagnosis" value={diagnosis.diagnosis} onChange={(e) => setDiagnosis({ ...diagnosis, diagnosis: e.target.value })} />
        <textarea className="form-control mb-3" placeholder="Medicines" value={diagnosis.medicines} onChange={(e) => setDiagnosis({ ...diagnosis, medicines: e.target.value })} />
        <button className="btn btn-primary">Save Prescription</button>
      </form>
    </div>
  );
}

import { useState } from 'react';
import { Skeleton } from '../ui/Skeleton';
import ConfirmModal from '../ui/ConfirmModal';
import SearchFilters from './SearchFilters';

interface PlanNegocio {
  id: number;
  nombre: string;
  duracion_dias: number;
  max_fotos: number;
  max_videos: number;
  precio: number;
  destacada: number;
  activo: number;
  creado_en: string;
  total_anuncios: number;
}

interface Props {
  planes: PlanNegocio[];
  loading: boolean;
  onRefresh: () => void;
}

interface FieldErrors {
  [key: string]: string;
}

const API_URL = '/api/admin/directorio-planes.php';

export default function PlanesNegocioTable({ planes, loading, onRefresh }: Props) {
  const [showModal, setShowModal] = useState(false);
  const [editingPlan, setEditingPlan] = useState<PlanNegocio | null>(null);
  const [deleteConfirm, setDeleteConfirm] = useState<PlanNegocio | null>(null);
  const [errorMsg, setErrorMsg] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [submitting, setSubmitting] = useState(false);
  const [search, setSearch] = useState('');
  const [estado, setEstado] = useState('todos');
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [bulkConfirm, setBulkConfirm] = useState<{ ids: number[]; message: string } | null>(null);
  const [bulkDeleting, setBulkDeleting] = useState(false);

  const [formData, setFormData] = useState({
    nombre: '',
    duracion_dias: 30,
    max_fotos: 5,
    max_videos: 0,
    precio: 0,
    destacada: 0,
    activo: 1,
  });

  const resetForm = () => {
    setFormData({
      nombre: '',
      duracion_dias: 30,
      max_fotos: 5,
      max_videos: 0,
      precio: 0,
    });
    setFieldErrors({});
  };

  const openCreate = () => {
    setEditingPlan(null);
    resetForm();
    setShowModal(true);
  };

  const openEdit = (plan: PlanNegocio) => {
    setEditingPlan(plan);
    setFormData({
      nombre: plan.nombre,
      duracion_dias: plan.duracion_dias,
      max_fotos: plan.max_fotos ?? 5,
      max_videos: plan.max_videos ?? 0,
      precio: plan.precio,
    });
    setFieldErrors({});
    setShowModal(true);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    setFieldErrors({});

    try {
      const token = localStorage.getItem('admin_token');
      const method = editingPlan ? 'PUT' : 'POST';
      const body = editingPlan ? { ...formData, id: editingPlan.id } : formData;

      const res = await fetch(API_URL, {
        method,
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
        body: JSON.stringify(body),
      });

      const data = await res.json();

      if (data.success) {
        setShowModal(false);
        resetForm();
        onRefresh();
      } else if (data.fieldErrors) {
        setFieldErrors(data.fieldErrors);
      } else {
        setErrorMsg(data.error || 'Error al guardar');
      }
    } catch (err) {
      setErrorMsg('Error de conexión');
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelete = async () => {
    if (!deleteConfirm) return;
    try {
      const token = localStorage.getItem('admin_token');
      const res = await fetch(`${API_URL}?id=${deleteConfirm.id}`, {
        method: 'DELETE',
        headers: { 'Authorization': 'Bearer ' + token },
      });
      const data = await res.json();
      if (data.success) {
        setDeleteConfirm(null);
        onRefresh();
      } else {
        setDeleteConfirm(null);
        setErrorMsg(data.error || 'Error al eliminar');
      }
    } catch (err) {
      setDeleteConfirm(null);
      setErrorMsg('Error de conexión');
    }
  };

  const toggleActivo = async (plan: PlanNegocio) => {
    try {
      const token = localStorage.getItem('admin_token');
      const res = await fetch(API_URL, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
        body: JSON.stringify({ id: plan.id, activo: plan.activo ? 0 : 1 }),
      });
      const data = await res.json();
      if (data.success) onRefresh(); else setErrorMsg(data.error || 'Error');
    } catch (err) {
      setErrorMsg('Error de conexión');
    }
  };

  const handleBulkDelete = (sel: Set<number>) => {
    if (sel.size === 0) return;
    setBulkConfirm({
      ids: Array.from(sel),
      message: `Estás a punto de eliminar ${sel.size} plan(es) de negocio seleccionado(s). Los planes con anuncios asociados no se podrán eliminar. Esta acción no se puede deshacer.`,
    });
  };

  const confirmBulkDelete = async () => {
    if (!bulkConfirm) return;
    const ids = bulkConfirm.ids;
    setBulkConfirm(null);
    setBulkDeleting(true);
    try {
      const token = localStorage.getItem('admin_token');
      const fallos: string[] = [];
      for (const id of ids) {
        const res = await fetch(`${API_URL}?id=${id}`, {
          method: 'DELETE',
          headers: { 'Authorization': 'Bearer ' + token },
        });
        const data = await res.json().catch(() => ({ success: false, error: 'Error de conexión' }));
        if (!data.success) fallos.push(`#${id}: ${data.error || 'Error'}`);
      }
      if (fallos.length > 0) {
        setErrorMsg(`No se pudieron eliminar ${fallos.length} plan(es): ${fallos.slice(0, 3).join(' | ')}`);
      }
      setSelected(new Set());
      onRefresh();
    } catch (err) {
      setErrorMsg('Error de conexión');
    } finally {
      setBulkDeleting(false);
    }
  };

  const toggleAllSelected = () => {
    setSelected(prev => {
      const allSelected = filteredPlanes.length > 0 && filteredPlanes.every(p => prev.has(p.id));
      const next = new Set(prev);
      if (allSelected) {
        next.clear();
      } else {
        filteredPlanes.forEach(p => next.add(p.id));
      }
      return next;
    });
  };

  const toggleRowSelected = (id: number) => {
    setSelected(prev => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id); else next.add(id);
      return next;
    });
  };

  const formatPrice = (price: number) => {
    if (price === 0) return 'Gratis';
    return new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', minimumFractionDigits: 0 }).format(price);
  };

  const filteredPlanes = planes.filter(p => {
    if (estado === 'activos' && p.activo !== 1) return false;
    if (estado === 'inactivos' && p.activo !== 0) return false;
    if (search) {
      const s = search.toLowerCase();
      return p.nombre.toLowerCase().includes(s);
    }
    return true;
  });

  return (
    <div>
      <div className="flex items-center gap-3 mb-6">
        <div className="flex-1">
          <SearchFilters
            search={search}
            onSearch={setSearch}
            placeholder="Buscar planes de negocio..."
            filters={[
              { key: 'todos', label: 'Todos' },
              { key: 'activos', label: 'Activos' },
              { key: 'inactivos', label: 'Inactivos' },
            ]}
            activeFilter={estado}
            onFilterChange={setEstado}
          />
        </div>
        <button onClick={openCreate} className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-medium flex items-center gap-2 transition-colors shrink-0">
          <i className="fas fa-plus"></i> Nuevo Plan
        </button>
      </div>

      {selected.size > 0 && (
        <div className="flex items-center justify-between px-4 py-3 mb-4 border border-[#2a2a3e] rounded-xl bg-red-500/5">
          <span className="text-sm text-gray-300"><span className="font-semibold text-white">{selected.size}</span> seleccionado(s)</span>
          <button type="button" onClick={() => handleBulkDelete(selected)}
            className="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg text-sm transition-colors">
            <i className="fas fa-trash-alt"></i> Eliminar seleccionados
          </button>
        </div>
      )}

      {/* Table */}
      <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-[#2a2a3e] text-left text-xs text-gray-400 uppercase">
                <th className="px-4 py-3 w-10">
                  <input type="checkbox" checked={filteredPlanes.length > 0 && filteredPlanes.every(p => selected.has(p.id))}
                    onChange={toggleAllSelected} className="w-4 h-4 text-blue-600 rounded focus:ring-blue-500" aria-label="Seleccionar todo" />
                </th>
                <th className="px-4 py-3">Plan</th>
                <th className="px-4 py-3">Duración</th>
                <th className="px-4 py-3">Fotos</th>
                <th className="px-4 py-3">Videos</th>
                <th className="px-4 py-3">Precio</th>
                <th className="px-4 py-3">Anuncios</th>
                <th className="px-4 py-3">Estado</th>
                <th className="px-4 py-3 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                [...Array(5)].map((_, i) => (
                  <tr key={i} className="border-b border-[#2a2a3e]">
                    <td className="px-4 py-3"><Skeleton width={16} height={16} /></td>
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        <Skeleton width={24} height={24} borderRadius={9999} />
                        <div>
                          <Skeleton width={120} height={20} className="mb-1" />
                          <Skeleton width={60} height={14} />
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3"><Skeleton width={80} height={20} /></td>
                    <td className="px-4 py-3"><Skeleton width={80} height={20} /></td>
                    <td className="px-4 py-3"><Skeleton width={50} height={20} /></td>
                    <td className="px-4 py-3"><Skeleton width={44} height={24} borderRadius={9999} /></td>
                    <td className="px-4 py-3 text-right"><Skeleton width={64} height={32} borderRadius={6} /></td>
                  </tr>
                ))
              ) : filteredPlanes.length === 0 ? (
                <tr>
                  <td colSpan={7} className="p-12 text-center">
                    <i className="fas fa-store text-4xl text-gray-600 mb-4"></i>
                    <p className="text-gray-400 mb-4">No hay planes de negocio</p>
                    <button onClick={openCreate} className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-medium transition-colors">
                      Crear plan
                    </button>
                  </td>
                </tr>
              ) : (
                filteredPlanes.map((plan) => (
                  <tr key={plan.id} className={`border-b border-[#2a2a3e] last:border-0 hover:bg-[#252538] transition-colors ${plan.activo === 0 ? 'opacity-50' : ''} ${selected.has(plan.id) ? 'bg-blue-500/10' : ''}`}>
                    <td className="px-4 py-3">
                      <input type="checkbox" checked={selected.has(plan.id)} onChange={() => toggleRowSelected(plan.id)}
                        className="w-4 h-4 text-blue-600 rounded focus:ring-blue-500" aria-label={`Seleccionar ${plan.nombre}`} />
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        {plan.destacada === 1 && (
                          <span className="px-2 py-0.5 rounded-full text-xs font-semibold text-white bg-amber-500">
                            <i className="fas fa-star mr-1"></i>Destacado
                          </span>
                        )}
                        <div className="text-white font-medium text-sm">{plan.nombre}</div>
                      </div>
                    </td>
                    <td className="px-4 py-3 text-gray-300 text-sm">
                      {plan.duracion_dias === 0 ? 'Permanente' : plan.duracion_dias + ' días'}
                    </td>
                    <td className="px-4 py-3 text-gray-300 text-sm">
                      {plan.max_fotos}
                    </td>
                    <td className="px-4 py-3 text-gray-300 text-sm">
                      {plan.max_videos}
                    </td>
                    <td className="px-4 py-3">
                      <span className={`text-sm font-medium ${plan.precio === 0 ? 'text-gray-400 italic' : 'text-emerald-400'}`}>
                        {formatPrice(plan.precio)}
                      </span>
                    </td>
                    <td className="px-4 py-3">
                      <span className="text-sm text-gray-300">
                        {plan.total_anuncios === 0 ? '—' : plan.total_anuncios}
                      </span>
                    </td>
                    <td className="px-4 py-3">
                      <button onClick={() => toggleActivo(plan)} className={`relative inline-flex h-6 w-11 items-center rounded-full transition-colors ${plan.activo === 1 ? 'bg-emerald-500' : 'bg-gray-600'}`}>
                        <span className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform ${plan.activo === 1 ? 'translate-x-6' : 'translate-x-1'}`} />
                      </button>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="flex items-center justify-end gap-2">
                        <button onClick={() => openEdit(plan)} className="w-8 h-8 flex items-center justify-center rounded-lg bg-[#2a2a3e] text-gray-400 hover:text-blue-400 hover:bg-blue-500/10 transition-colors" title="Editar">
                          <i className="fas fa-edit text-sm"></i>
                        </button>
                        <button onClick={() => setDeleteConfirm(plan)} className="w-8 h-8 flex items-center justify-center rounded-lg bg-[#2a2a3e] text-gray-400 hover:text-red-400 hover:bg-red-500/10 transition-colors" title="Eliminar">
                          <i className="fas fa-trash-alt text-sm"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Crear/Editar */}
      {showModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setShowModal(false)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-lg max-h-[90vh] overflow-y-auto" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between p-6 border-b border-[#2a2a3e]">
              <h3 className="text-lg font-semibold text-white">
                <i className={`fas fa-${editingPlan ? 'edit' : 'plus'} mr-2`}></i>
                {editingPlan ? 'Editar Plan de Negocio' : 'Nuevo Plan de Negocio'}
              </h3>
              <button onClick={() => setShowModal(false)} className="text-gray-400 hover:text-white transition-colors">
                <i className="fas fa-times"></i>
              </button>
            </div>

            <form onSubmit={handleSubmit} className="p-6 space-y-4">
              <div className={fieldErrors.nombre ? 'space-y-1' : ''}>
                <label className="block text-sm text-gray-400 mb-1">Nombre *</label>
                <input type="text" value={formData.nombre} onChange={(e) => setFormData({ ...formData, nombre: e.target.value })}
                  className={`w-full bg-[#252538] border rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 ${fieldErrors.nombre ? 'border-red-500' : 'border-[#2a2a3e]'}`}
                  placeholder="Ej: Destacado" />
                {fieldErrors.nombre && <p className="text-red-400 text-xs">{fieldErrors.nombre}</p>}
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className={fieldErrors.duracion_dias ? 'space-y-1' : ''}>
                  <label className="block text-sm text-gray-400 mb-1">Duración (días) *</label>
                  <input type="number" min={0} value={formData.duracion_dias} onChange={(e) => setFormData({ ...formData, duracion_dias: parseInt(e.target.value) || 0 })}
                    className={`w-full bg-[#252538] border rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 ${fieldErrors.duracion_dias ? 'border-red-500' : 'border-[#2a2a3e]'}`} />
                  <p className="text-gray-500 text-xs">0 = Permanente</p>
                  {fieldErrors.duracion_dias && <p className="text-red-400 text-xs">{fieldErrors.duracion_dias}</p>}
                </div>
                <div className={fieldErrors.precio ? 'space-y-1' : ''}>
                  <label className="block text-sm text-gray-400 mb-1">Precio (CLP)</label>
                  <input type="number" min={0} step="1" value={formData.precio} onChange={(e) => setFormData({ ...formData, precio: parseFloat(e.target.value) || 0 })}
                    className={`w-full bg-[#252538] border rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 ${fieldErrors.precio ? 'border-red-500' : 'border-[#2a2a3e]'}`} />
                  {fieldErrors.precio && <p className="text-red-400 text-xs">{fieldErrors.precio}</p>}
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className={fieldErrors.max_fotos ? 'space-y-1' : ''}>
                  <label className="block text-sm text-gray-400 mb-1">Máx. Fotos</label>
                  <input type="number" min={0} value={formData.max_fotos} onChange={(e) => setFormData({ ...formData, max_fotos: parseInt(e.target.value) || 0 })}
                    className={`w-full bg-[#252538] border rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 ${fieldErrors.max_fotos ? 'border-red-500' : 'border-[#2a2a3e]'}`} />
                  <p className="text-gray-500 text-xs">Fotos por anuncio</p>
                  {fieldErrors.max_fotos && <p className="text-red-400 text-xs">{fieldErrors.max_fotos}</p>}
                </div>
                <div className={fieldErrors.max_videos ? 'space-y-1' : ''}>
                  <label className="block text-sm text-gray-400 mb-1">Máx. Videos</label>
                  <input type="number" min={0} value={formData.max_videos} onChange={(e) => setFormData({ ...formData, max_videos: parseInt(e.target.value) || 0 })}
                    className={`w-full bg-[#252538] border rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 ${fieldErrors.max_videos ? 'border-red-500' : 'border-[#2a2a3e]'}`} />
                  <p className="text-gray-500 text-xs">Videos por anuncio</p>
                  {fieldErrors.max_videos && <p className="text-red-400 text-xs">{fieldErrors.max_videos}</p>}
                </div>
              </div>

              <div className="flex justify-end gap-3 pt-2">
                <button type="button" onClick={() => setShowModal(false)}
                  className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button type="submit" disabled={submitting}
                  className="px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white rounded-lg text-sm font-medium flex items-center gap-2 transition-colors">
                  {submitting && <i className="fas fa-spinner fa-spin"></i>}
                  {editingPlan ? 'Actualizar' : 'Crear'} Plan
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Error */}
      {errorMsg && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setErrorMsg('')}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm p-6" onClick={(e) => e.stopPropagation()}>
            <div className="text-center mb-6">
              <div className="w-14 h-14 bg-red-500/10 rounded-full flex items-center justify-center mx-auto mb-4">
                <i className="fas fa-exclamation-circle text-red-400 text-xl"></i>
              </div>
              <h3 className="text-lg font-semibold text-white mb-2">Error</h3>
              <p className="text-gray-400 text-sm">{errorMsg}</p>
            </div>
            <button onClick={() => setErrorMsg('')} className="w-full px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">
              Cerrar
            </button>
          </div>
        </div>
      )}

      {/* Modal Eliminar */}
      {deleteConfirm && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setDeleteConfirm(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md p-6" onClick={(e) => e.stopPropagation()}>
            <div className="text-center mb-6">
              <div className="w-14 h-14 bg-red-500/10 rounded-full flex items-center justify-center mx-auto mb-4">
                <i className="fas fa-exclamation-triangle text-red-400 text-xl"></i>
              </div>
              <h3 className="text-lg font-semibold text-white mb-2">¿Eliminar plan?</h3>
              <p className="text-gray-400 text-sm">¿Eliminar <strong className="text-white">"{deleteConfirm.nombre}"</strong>?{(deleteConfirm.total_anuncios ?? 0) > 0 && <span className="block mt-2 text-yellow-400"> Tiene {deleteConfirm.total_anuncios} anuncio(s) asociado(s).</span>}</p>
            </div>
            <div className="flex gap-3">
              <button onClick={() => setDeleteConfirm(null)} className="flex-1 px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
              <button onClick={handleDelete} disabled={(deleteConfirm.total_anuncios ?? 0) > 0} className="flex-1 px-4 py-2 bg-red-600 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-lg text-sm font-medium transition-colors">
                <i className="fas fa-trash-alt mr-1"></i> Eliminar
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Eliminar en lote */}
      <ConfirmModal
        isOpen={bulkConfirm !== null}
        title="Eliminar seleccionados"
        message={bulkConfirm?.message || ''}
        confirmText={bulkDeleting ? 'Eliminando...' : 'Eliminar'}
        cancelText="Cancelar"
        variant="danger"
        confirmDisabled={bulkDeleting}
        onConfirm={confirmBulkDelete}
        onCancel={() => setBulkConfirm(null)}
      />
    </div>
  );
}

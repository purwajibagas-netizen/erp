import Swal from 'sweetalert2'
import 'sweetalert2/dist/sweetalert2.min.css'

const base = {
  confirmButtonColor: '#245b83',
  cancelButtonColor: '#8493a3',
  buttonsStyling: true,
}

export const alerts = {
  success(title: string, text?: string) {
    return Swal.fire({ ...base, icon: 'success', title, text })
  },
  error(title: string, text?: string) {
    return Swal.fire({ ...base, icon: 'error', title, text })
  },
  async confirm(title: string, text: string) {
    const result = await Swal.fire({
      ...base, icon: 'warning', title, text,
      showCancelButton: true, confirmButtonText: 'Ya, lanjutkan',
      cancelButtonText: 'Batal', reverseButtons: true,
    })
    return result.isConfirmed
  },
  toastSuccess(title: string) {
    return Swal.fire({
      ...base, toast: true, position: 'top-end', icon: 'success',
      title, showConfirmButton: false, timer: 2600, timerProgressBar: true,
    })
  },
}

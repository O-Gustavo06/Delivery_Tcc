// Carrega o Maps JavaScript API sob demanda (so quando a aba Mapa abre), sem dependencia npm.
// A chave vem de motoboy/.env.local -> VITE_GOOGLE_MAPS_API_KEY.
export const MAPS_KEY = import.meta.env.VITE_GOOGLE_MAPS_API_KEY || ''

// Ponto fixo de partida deste projeto: campus da UNIMAR em Marilia.
// VITE_EMPRESA_LAT / VITE_EMPRESA_LNG podem sobrescrever o ponto em outra instalacao.
const PONTO_PARTIDA_UNIMAR = { lat: -22.2347, lng: -49.9706 }
const envLat = parseFloat(import.meta.env.VITE_EMPRESA_LAT)
const envLng = parseFloat(import.meta.env.VITE_EMPRESA_LNG)
export const EMPRESA =
  Number.isFinite(envLat) && Number.isFinite(envLng) ? { lat: envLat, lng: envLng } : PONTO_PARTIDA_UNIMAR
export const CENTRO_PADRAO = EMPRESA

export class MapsError extends Error {
  constructor(code, message) {
    super(message)
    this.code = code
  }
}

let loadPromise = null
let authFailed = false
const authListeners = new Set()
const CALLBACK_NAME = '__motoboyGoogleMapsLoaded'

// O Google chama essa funcao global quando a chave e invalida / restrita / sem faturamento.
window.gm_authFailure = () => {
  authFailed = true
  authListeners.forEach((fn) => fn())
}

export function onMapsAuthFailure(fn) {
  authListeners.add(fn)
  if (authFailed) fn()
  return () => authListeners.delete(fn)
}

export function loadGoogleMaps() {
  if (!MAPS_KEY) {
    return Promise.reject(
      new MapsError('NO_KEY', 'Chave do Google Maps nao configurada (VITE_GOOGLE_MAPS_API_KEY).'),
    )
  }
  if (window.google?.maps?.Map && window.google?.maps?.geometry?.encoding) {
    return Promise.resolve(window.google.maps)
  }
  if (loadPromise) return loadPromise

  loadPromise = new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src =
      'https://maps.googleapis.com/maps/api/js' +
      `?key=${encodeURIComponent(MAPS_KEY)}&v=weekly&libraries=geometry&loading=async&language=pt-BR&region=BR&callback=${CALLBACK_NAME}`
    script.async = true
    window[CALLBACK_NAME] = () => {
      delete window[CALLBACK_NAME]
      resolve(window.google.maps)
    }
    script.onerror = () => {
      delete window[CALLBACK_NAME]
      loadPromise = null
      script.remove()
      reject(new MapsError('LOAD_FAILED', 'Nao foi possivel carregar o Google Maps. Verifique a internet.'))
    }
    document.head.appendChild(script)
  })

  return loadPromise
}

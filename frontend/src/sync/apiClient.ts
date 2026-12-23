import type {
  AuthUserSnapshot,
  CategoryRecord,
  DeviceRecord,
  ProductRecord,
  SaleSyncPayload,
  ShiftSyncPayload,
  ShopSettingsRecord,
  VariantRecord,
} from './db'
import type { DeviceType, ShiftStatus } from '@/pos/types'

export interface ServerShiftSnapshot {
  id: string
  device_id: string
  opened_by_user_id: number
  closed_by_user_id: number | null
  status: ShiftStatus
  opening_float_cents: number
  expected_cash_cents: number | null
  counted_cash_cents: number | null
  variance_cents: number | null
  opened_at: string | null
  closed_at: string | null
  notes: string | null
}

export interface DeviceWithShiftRecord extends DeviceRecord {
  is_active?: boolean
  active_shift: ServerShiftSnapshot | null
}

export interface ListDevicesResponse {
  devices: DeviceWithShiftRecord[]
}

export interface CreateDeviceRequest {
  code: string
  name: string
  type: DeviceType
  paired_device_id?: string | null
}

export interface CreateDeviceResponse {
  device: DeviceWithShiftRecord
}

export interface ActiveShiftResponse {
  device: DeviceWithShiftRecord
  active_shift: ServerShiftSnapshot | null
}

export interface LoginResponse {
  token: string
  user: AuthUserSnapshot
  device: DeviceRecord | null
}

export interface VerifyPinResponse {
  approved: boolean
  approver: {
    id: number
    name: string
    role: string
  }
}

export interface BootstrapProductPayload extends ProductRecord {
  variants: VariantRecord[]
}

export interface BootstrapResponse {
  server_time: string
  shop_settings: Omit<ShopSettingsRecord, 'id'> | null
  categories: CategoryRecord[]
  products: BootstrapProductPayload[]
  devices: DeviceRecord[]
  deleted: {
    category_ids: number[]
    product_ids: number[]
    variant_ids: number[]
  }
}

export interface ShiftSyncResultItem {
  id: string
  status: 'created' | 'updated' | 'duplicate'
  shift: {
    id: string
    device_id: string
    opened_by_user_id: number
    closed_by_user_id: number | null
    status: ShiftStatus
    opening_float_cents: number
    expected_cash_cents: number | null
    counted_cash_cents: number | null
    variance_cents: number | null
    opened_at: string | null
    closed_at: string | null
    notes: string | null
  }
}

export interface ShiftSyncResponse {
  server_time: string
  results: ShiftSyncResultItem[]
}

export interface SaleSyncResultItem {
  id: string
  receipt_number: string
  status: 'created' | 'duplicate'
  sync_discrepancy: boolean
}

export interface SaleSyncResponse {
  server_time: string
  results: SaleSyncResultItem[]
}

export interface ScannerScanRequest {
  barcode: string
  scanner_device_id: string
  target_device_id?: string | null
  quantity?: number
}

export interface ScannerScanResponse {
  broadcasted: boolean
  target_device_id: string
  barcode: string
  quantity: number
  matched: boolean
  variant: {
    id: number
    product_id: number
    product_name: string | null
    variant_name: string
    sku: string
    barcode: string | null
    price_cents: number
  } | null
  scanned_at: string
}

export class PosApiError extends Error {
  readonly status: number
  readonly validationErrors: Record<string, string[]>

  constructor(message: string, status: number, validationErrors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'PosApiError'
    this.status = status
    this.validationErrors = validationErrors
  }
}

export interface PosApiClientOptions {
  baseUrl?: string
  getToken?: () => string | null
  fetchImpl?: typeof fetch
  timeoutMs?: number
}

const DEFAULT_REQUEST_TIMEOUT_MS = 25_000

export class PosApiClient {
  private readonly baseUrl: string
  private readonly getToken: () => string | null
  private readonly fetchImpl: typeof fetch
  private readonly timeoutMs: number

  constructor(options: PosApiClientOptions = {}) {
    const rawBase =
      options.baseUrl ??
      (import.meta.env.VITE_API_URL as string | undefined) ??
      'http://localhost:8000/api'
    this.baseUrl = rawBase.replace(/\/+$/, '')
    this.getToken = options.getToken ?? (() => null)
    this.fetchImpl = options.fetchImpl ?? ((...args) => fetch(...args))
    this.timeoutMs = options.timeoutMs ?? DEFAULT_REQUEST_TIMEOUT_MS
  }

  async login(staffId: string, password: string, deviceCode?: string): Promise<LoginResponse> {
    const payload: Record<string, string> = {
      staff_id: staffId,
      password,
    }
    if (deviceCode && deviceCode.trim() !== '') {
      payload.device_code = deviceCode.trim()
    }

    return this.request<LoginResponse>('/auth/login', {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  }

  async getCurrentUser(): Promise<AuthUserSnapshot> {
    return this.request<AuthUserSnapshot>('/user', { method: 'GET' })
  }

  async logout(): Promise<{ message: string }> {
    return this.request<{ message: string }>('/auth/logout', { method: 'POST' })
  }

  async pinSwitch(pin: string, deviceCode: string): Promise<LoginResponse> {
    return this.request<LoginResponse>('/auth/pin-switch', {
      method: 'POST',
      body: JSON.stringify({
        pin,
        device_code: deviceCode,
      }),
    })
  }

  async verifyPin(pin: string, action: string, deviceCode?: string): Promise<VerifyPinResponse> {
    return this.request<VerifyPinResponse>('/auth/verify-pin', {
      method: 'POST',
      body: JSON.stringify({
        pin,
        action,
        device_code: deviceCode,
      }),
    })
  }

  async listDevices(): Promise<ListDevicesResponse> {
    return this.request<ListDevicesResponse>('/devices', { method: 'GET' })
  }

  async createDevice(payload: CreateDeviceRequest): Promise<CreateDeviceResponse> {
    return this.request<CreateDeviceResponse>('/devices', {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  }

  async getDeviceActiveShift(deviceId: string): Promise<ActiveShiftResponse> {
    return this.request<ActiveShiftResponse>(`/devices/${encodeURIComponent(deviceId)}/active-shift`, {
      method: 'GET',
    })
  }

  async bootstrap(updatedSince?: string | null): Promise<BootstrapResponse> {
    const query = updatedSince ? `?updated_since=${encodeURIComponent(updatedSince)}` : ''
    return this.request<BootstrapResponse>(`/pos/bootstrap${query}`, { method: 'GET' })
  }

  async syncShifts(shifts: ShiftSyncPayload[]): Promise<ShiftSyncResponse> {
    return this.request<ShiftSyncResponse>('/sync/shifts', {
      method: 'POST',
      body: JSON.stringify({ shifts }),
    })
  }

  async syncSales(sales: SaleSyncPayload[]): Promise<SaleSyncResponse> {
    return this.request<SaleSyncResponse>('/sync/sales', {
      method: 'POST',
      body: JSON.stringify({ sales }),
    })
  }

  async scanBarcode(payload: ScannerScanRequest): Promise<ScannerScanResponse> {
    return this.request<ScannerScanResponse>('/scanner/scan', {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  }

  private async request<T>(path: string, init: RequestInit): Promise<T> {
    const headers = new Headers(init.headers)
    headers.set('Accept', 'application/json')
    if (init.body !== undefined && !headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json')
    }

    const token = this.getToken()
    if (token) {
      headers.set('Authorization', `Bearer ${token}`)
    }

    const controller = init.signal ? null : new AbortController()
    const timer =
      controller && this.timeoutMs > 0
        ? setTimeout(() => controller.abort(), this.timeoutMs)
        : null

    let response: Response
    try {
      response = await this.fetchImpl(`${this.baseUrl}${path}`, {
        ...init,
        headers,
        signal: init.signal ?? controller?.signal,
      })
    } catch (err) {
      if (err instanceof DOMException && err.name === 'AbortError') {
        throw new PosApiError('Request timed out. Check your network connection.', 0)
      }
      throw err
    } finally {
      if (timer !== null) {
        clearTimeout(timer)
      }
    }

    const contentType = response.headers.get('content-type') ?? ''
    const isJson = contentType.includes('application/json')
    const data = isJson ? ((await response.json()) as Record<string, unknown>) : null

    if (!response.ok) {
      const message =
        (typeof data?.message === 'string' && data.message) ||
        `API request failed with HTTP ${String(response.status)}`
      const errors =
        data?.errors && typeof data.errors === 'object'
          ? (data.errors as Record<string, string[]>)
          : {}
      throw new PosApiError(message, response.status, errors)
    }

    return data as T
  }
}

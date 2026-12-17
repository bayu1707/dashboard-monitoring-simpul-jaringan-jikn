import type { Geometry } from 'geojson';
export type Coordinates = [number, number]; // latitude, longitude (GeoJSON memakai urutan sebaliknya)
export type Bounds = [Coordinates, Coordinates];
export type CoordinateVerificationMethod =
  | 'google-maps-place'
  | 'official-map-embed'
  | 'official-published-coordinates';
export interface Metric {
  value: number | null;
  definition: string;
  scope: string;
  snapshotId: string;
  referenceDate: string;
}
export interface SnapshotMetadata {
  id: string;
  sources: string[];
  capturedAt: string; // ISO 8601 dengan zona waktu
  referenceDate: string;
  coverage: 'full' | 'partial';
  datasetKind: 'verified' | 'empty' | 'demo' | 'excel' | 'pilot' | 'database' | 'development' | 'api';
  coverageDescription?: string;
  metricDefinitions: Record<string, string>;
  verificationNotes: string[];
  nationalTotal: Metric | null;
  sampleTotal?: Metric | null;
}
export interface Wilayah {
  id: string;
  name: string;
  level: 'province' | 'kabKota';
  provinceId: string | null;
  geometry: Geometry | null;
  bounds: Bounds | null;
  labelPosition: Coordinates | null;
  labelPositionSource?: string;
  source: string;
  sourceId: string | null;
  geometryUrl?: string;
}
export interface Kategori {
  id: string;
  name: string;
}
export interface ReferenceData {
  provinces: Wilayah[];
  kabKota: Wilayah[];
  jenisInstansi: Kategori[];
  archiveCategories: Kategori[];
  metadata: SnapshotMetadata;
}
export interface Instansi {
  address?: string;
  id: string;
  name: string;
  kode: string | null;
  jenisId: string | null;
  provinceId: string | null;
  kabKotaId: string | null;
  provinceName: string | null;
  kabKotaName: string | null;
  email: string | null;
  phone: string | null;
  contactSource?: string;
  contactVerificationStatus?: 'needs-review' | 'unavailable';
  contactNotes?: string;
  joinedYear: number | null;
  status: string | null;
  logoUrl: string | null;
  coordinates: Coordinates | null;
  coordinateSource?: string;
  coordinatesVerifiedAt?: string;
  coordinatesVerificationNotes?: string;
  coordinatesVerificationMethod?: CoordinateVerificationMethod;
  coordinateLocationLabel?: string;
  sourceUpdatedAt: string | null;
  source: string;
  locationVerificationStatus?: 'verified' | 'needs-review' | 'unresolved';
  locationVerificationNotes?: string;
  joinedYearSource?: string;
  landingPageUrl?: string | null;
  landingPageSource?: string | null;
  landingPageVerificationStatus?: 'verified' | 'needs-review' | 'unavailable';
  landingPageVerifiedAt?: string | null;
}
export interface StatistikSimpul {
  jumlahArsip: Metric;
  penciptaArsip: Metric;
  kopiDigital: Metric;
}
export interface TrenInput {
  year: number;
  count: number | null;
}
export interface DistribusiArsip {
  categoryId: string;
  label: string;
  count: number | null;
}
export interface PenciptaArsip {
  id: string;
  name: string;
  count: number | null;
}
export interface StatistikRecord {
  instansiId: string;
  statistik: StatistikSimpul;
  trenInput: TrenInput[] | null;
  distribusiArsip: DistribusiArsip[] | null;
  penciptaArsip: PenciptaArsip[] | null;
  multiCreator: boolean | null;
  monthlyAdded: { yearMonth: string; count: number } | null;
}
export interface SnapshotData {
  metadata: SnapshotMetadata;
  instansi: Instansi[];
  statistics: StatistikRecord[];
}
export interface InstansiDetail extends Omit<StatistikRecord, 'instansiId'> {
  instansi: Instansi;
  metadata: SnapshotMetadata;
}
export type ExplorationLevel = 'nasional' | 'provinsi' | 'instansi';
export interface ExplorationState {
  level: ExplorationLevel;
  provinceId: string | null;
  kabKotaId: string | null;
  jenisId: string | null;
}
export interface MapSession {
  datasetKind?: SnapshotMetadata['datasetKind'];
  query: string;
  center: Coordinates;
  zoom: number;
  listScroll: number;
  listOpen: boolean;
  detailId?: string;
}
export interface InstansiRepository {
  getReferenceData(): Promise<ReferenceData>;
  getKabKotaGeometry?(provinceId: string): Promise<Wilayah[]>;
  listInstansi(
    filters?: Partial<ExplorationState> & { search?: string },
  ): Promise<{ items: Instansi[]; metadata: SnapshotMetadata }>;
  /** summary: cukup data popup (statistik + profil); mode yang datanya lokal mengabaikannya. */
  getInstansiDetail(
    id: string,
    options?: { summary?: boolean },
  ): Promise<InstansiDetail | null>;
}

declare function route(name: string, params?: Record<string, string | number | null | undefined>): string;

declare module 'maplibre-gl' {
    const Map: new (options: any) => any;
    const Marker: new (options: any) => any;
    const Popup: new (options: any) => any;
    const NavigationControl: new () => any;
    export { Map, Marker, Popup, NavigationControl };
    export type LngLatLike = [number, number] | { lng: number; lat: number };
}

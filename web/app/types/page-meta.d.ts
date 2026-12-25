declare module '#app' {
  interface PageMeta {
    managersOnly?: boolean
    /** The page belongs to the materials module and does not open when the module is off. */
    needsMaterials?: boolean
  }
}

export {}

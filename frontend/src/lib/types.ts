// Shapes returned by the Laravel API.

export type TranslationStatus = "original" | "machine" | "edited";
/** locale -> field -> status */
export type StatusMap = Record<string, Record<string, TranslationStatus>>;
/** field -> locale -> text */
export type TranslationsMap<F extends string> = Record<F, Record<string, string>>;

export type CompanyStatus = "draft" | "published";
export type CompanyRole = "owner" | "admin" | "member";

export type LogoUrls = { sm: string; lg: string } | null;
export type ProductImageUrls = { thumb: string; large: string };

export type Taxonomy = {
  sectors: { key: string; label: string }[];
  countries: string[];
  /** The same countries by region. */
  regions: { asia: string[]; europe: string[] };
  sizes: string[];
  locales: string[];
};

export type EditableProduct = {
  id: number;
  slug: string;
  translations: TranslationsMap<"name" | "description">;
  translation_status: StatusMap;
  sector: string | null;
  position: number;
  images: ({ id: number } & ProductImageUrls)[];
};

export type EditableCompany = {
  id: number;
  slug: string;
  name: string;
  source_locale: string;
  translations: TranslationsMap<"tagline" | "description">;
  translation_status: StatusMap;
  country: string;
  sector: string;
  size: string | null;
  founded_year: number | null;
  website: string | null;
  email: string | null;
  phone: string | null;
  city: string | null;
  address: string | null;
  /** People in charge, shown to members of Pro companies. */
  contacts: ContactPerson[];
  /** Email and phone (and, for Pro members, the address) shown on the public profile. */
  show_contact: boolean;
  logo: LogoUrls;
  status: CompanyStatus;
  published_at: string | null;
  verified: boolean;
  /** Suspended by the platform team: hidden and unable to write. */
  suspended: boolean;
  role: CompanyRole | null;
  /** The company's plan and what it allows. */
  plan: string;
  features: {
    translation: boolean;
    chat_translation: boolean;
    ai_search: boolean;
    contact_people: boolean;
  };
  products?: EditableProduct[];
};

export type PublicProduct = {
  slug: string;
  name: string;
  description: string | null;
  machine_translated: { name: boolean; description: boolean };
  sector: { key: string; label: string } | null;
  images: ProductImageUrls[];
  company?: { slug: string; name: string };
};

export type PublicCompany = {
  slug: string;
  name: string;
  tagline: string | null;
  description: string | null;
  machine_translated: { tagline: boolean; description: boolean };
  source_locale: string;
  country: string;
  sector: { key: string; label: string };
  size: string | null;
  founded_year: number | null;
  website: string | null;
  city: string | null;
  /** Email or phone can be revealed via /companies/{slug}/contact-details. */
  has_contact_details: boolean;
  /** The address or contact people exist, revealed there to members of Pro companies. */
  has_pro_contact_details: boolean;
  logo: LogoUrls;
  verified: boolean;
  /** False for profiles imported from public sources that no one has taken over yet. */
  claimed: boolean;
  /** Where an unclaimed imported profile's data comes from. */
  source: { name: string; url: string | null } | null;
  products: PublicProduct[];
};

/** An unclaimed company, as shown when searching for your own. */
export type ClaimCandidate = {
  slug: string;
  name: string;
  country: string;
  city: string | null;
  sector: { key: string; label: string };
  website_domain: string | null;
};

/** Whether, and how, the current user can take over a company profile. */
export type ClaimInfo = {
  company: ClaimCandidate;
  claimed: boolean;
  /** The user already belongs to this company. */
  member: boolean;
  /** Their verified email is on the company's domain: no review needed. */
  instant: boolean;
  /** They have a request waiting for review. */
  pending: boolean;
};

/** A company as a directory search result. */
export type DirectoryCompany = {
  slug: string;
  name: string;
  tagline: string | null;
  country: string;
  city: string | null;
  sector: { key: string; label: string };
  size: string | null;
  logo: LogoUrls;
  verified: boolean;
  claimed: boolean;
  products_count: number;
};

/** Counts per filter option: group -> value -> count. */
export type DirectoryFacets = Record<"country" | "sector" | "size", Record<string, number>>;

export type DirectoryResults = {
  data: DirectoryCompany[];
  meta: { total: number; page: number; per_page: number; last_page: number };
  /** Null when the search engine can't count (filters then show without numbers). */
  facets: DirectoryFacets | null;
};

export type ContactPurpose =
  "buying" | "supplying" | "distribution" | "partnership" | "investment" | "other";
export const CONTACT_PURPOSES: ContactPurpose[] = [
  "buying",
  "supplying",
  "distribution",
  "partnership",
  "investment",
  "other",
];

export type ConversationStatus = "pending" | "open" | "declined";

/** The other company in a thread. */
export type CompanyBadge = {
  id: number;
  slug: string;
  name: string;
  country: string;
  logo: LogoUrls;
  published: boolean;
};

export type ConversationSummary = {
  id: number;
  status: ConversationStatus;
  purpose: ContactPurpose;
  subject: string;
  /** Sent to this company (vs. sent by it). */
  incoming: boolean;
  company: CompanyBadge;
  last_message: { excerpt: string; mine: boolean; at: string } | null;
  unread: boolean;
  created_at: string;
};

export type ChatAttachment = { id: number; name: string; size: number; mime: string };

export type ChatMessage = {
  id: number;
  room_id: number;
  /** The company that wrote it: the message is "mine" when it's the viewer's side. */
  company_id: number;
  author: string | null;
  body: string | null;
  /** The language the translator detected, once the message was translated. */
  source_locale: string | null;
  /** The translation into the viewer's account language, if there is one. */
  translation: { locale: string; body: string } | null;
  attachments: ChatAttachment[];
  at: string;
  /** Sent from this browser, waiting for the server (optimistic). */
  pending?: boolean;
};

export type ChatRoom = {
  id: number;
  title: string;
  translation_enabled: boolean;
  last_message_at: string | null;
  last_message: { excerpt: string | null; company_id: number } | null;
  unread?: boolean;
};

export type ChatTranslationState = {
  /** Both companies are on Pro (and the service is configured). */
  available: boolean;
  /** The viewer's own company is on Pro. */
  own_plan: boolean;
  /** The viewer's company has used its monthly allowance. */
  limit_reached: boolean;
  /** The viewer's account language: translations are made into it. */
  locale: string;
};

export type ConversationDetail = Omit<ConversationSummary, "last_message" | "unread"> & {
  /** The user's own company in this thread. */
  side: CompanyBadge;
  can_answer: boolean;
  can_write: boolean;
  rooms: ChatRoom[];
  translation: ChatTranslationState;
};

/** company id -> unread conversations and open requests */
export type InboxCounts = Record<string, { unread: number; requests: number }>;

export type DailyStats = { date: string; profile_views: number; search_appearances: number };
export type StatTotals = {
  profile_views: number;
  search_appearances: number;
  contact_requests: number;
};
export type CompletenessKey =
  "claimed" | "description" | "tagline" | "logo" | "products" | "website" | "city";
/** A usage counter against a plan limit (null = unlimited). */
export type Usage = { used: number; limit: number | null };

/** The company dashboard: visibility, inbox, profile, team and plan. */
export type Dashboard = {
  company: {
    id: number;
    name: string;
    slug: string;
    status: CompanyStatus;
    logo: LogoUrls;
    role: CompanyRole;
    /** Suspended by the platform team: hidden and unable to write. */
    suspended: boolean;
  };
  stats: {
    period_days: number;
    /** One entry per day, oldest first, today last. */
    days: DailyStats[];
    totals: StatTotals;
    /** The same totals for the period before. */
    previous: StatTotals;
  };
  inbox: {
    unread: number;
    requests: number;
    recent_requests: {
      id: number;
      subject: string;
      purpose: ContactPurpose;
      company: CompanyBadge;
      created_at: string;
    }[];
  };
  completeness: {
    score: number;
    checks: { key: CompletenessKey; points: number; done: boolean }[];
  };
  /** Open invitations are only counted for owners and admins. */
  team: { members: number; invitations: number | null };
  plan: {
    key: string;
    usage: Record<"daily_requests" | "team_members" | "products", Usage>;
  };
};

export type TeamMember = {
  id: number;
  name: string;
  email: string;
  role: CompanyRole;
  joined_at: string;
  you: boolean;
};

export type SentInvitation = {
  id: number;
  email: string;
  role: CompanyRole;
  invited_by: string | null;
  expires_at: string;
  expired: boolean;
};

export type Team = {
  company: { id: number; name: string; slug: string };
  role: CompanyRole;
  members: TeamMember[];
  /** Only for owners and admins. */
  invitations: SentInvitation[];
  limit: number | null;
};

/** An invitation the current user received. */
export type ReceivedInvitation = {
  id: number;
  company: { id: number; name: string; slug: string };
  role: CompanyRole;
  invited_by: string | null;
  expires_at: string;
};

export type BillingInterval = "month" | "year";

/** A plan as shown on the pricing page (amounts in cents). */
export type PlanInfo = {
  key: string;
  features: {
    translation: boolean;
    chat_translation: boolean;
    ai_search: boolean;
    contact_people: boolean;
  };
  limits: Record<"daily_requests" | "team_members" | "products", number | null>;
  prices: Partial<Record<BillingInterval, { amount: number }>>;
};

export type Plans = {
  data: PlanInfo[];
  currency: string;
  /** Subscriptions can be bought (Stripe is set up). */
  available: boolean;
};

export type Invoice = {
  id: string;
  number: string | null;
  date: string;
  total: number;
  currency: string;
  status: string;
  url: string | null;
  pdf: string | null;
};

/** A company's subscription, for its owners. */
export type Billing = {
  company: { id: number; name: string };
  plan: string;
  available: boolean;
  subscription: {
    status: string;
    interval: BillingInterval | null;
    /** A payment failed; Stripe is retrying. */
    past_due: boolean;
    /** Cancelled: paid plan until this date. */
    ends_at: string | null;
  } | null;
  payment_method: { type: string; last4: string } | null;
  invoices: Invoice[];
};

/** What the landing page shows. */
export type HomeData = {
  featured: DirectoryCompany[];
  stats: { companies: number; countries: number; asia: number; europe: number };
};

/** The pages the sitemaps list (see backend SitemapController). */
export type SitemapIndex = {
  views: { country: string | null; sector: string | null; updated_at: string | null }[];
  updated_at: string | null;
  /** Pages of companies, numbered from 1. */
  pages: number;
};

export type SitemapCompany = {
  slug: string;
  updated_at: string | null;
  products: { slug: string; updated_at: string | null }[];
};

/** A person in charge a company lists on its profile. */
export type ContactPerson = {
  name: string;
  role: string | null;
  email: string | null;
  phone: string | null;
};

/** What /companies/{slug}/contact-details reveals. */
export type ContactDetails = {
  email: string | null;
  phone: string | null;
  /** Only for members of Pro companies. */
  address: string | null;
  city: string | null;
  contacts: ContactPerson[];
  /** The address or contact people exist, but the viewer isn't on Pro. */
  locked: boolean;
};

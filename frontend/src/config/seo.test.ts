import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import {
  BUSINESS,
  brokerageJsonLd,
  canonicalUrl,
  organisationJsonLd,
  renderSeoHead,
  SEO_ROUTES,
  websiteJsonLd,
  type JsonLd,
} from './seo';

const org = organisationJsonLd() as Record<string, unknown>;
const broker = brokerageJsonLd() as Record<string, unknown>;
const website = websiteJsonLd() as Record<string, unknown>;

describe('seo: agent-readiness structured data', () => {
  it('emits a complete Organization JSON-LD node for the business', () => {
    assert.equal(org['@type'], 'Organization');
    assert.equal(org['@id'], 'https://taisartownhub.com/#organization');
    assert.equal(org['name'], BUSINESS.name);
    assert.equal(org['url'], 'https://taisartownhub.com/');
    assert.ok(String(org['telephone']).length > 0);
    assert.ok(String(org['email']).length > 0);
    assert.ok(org['address']);
    assert.ok(org['geo']);
    assert.ok(org['areaServed']);
    assert.ok(Array.isArray(org['sameAs']) && (org['sameAs'] as unknown[]).length > 0);
    assert.ok(Array.isArray(org['openingHoursSpecification']));
  });

  it('emits the RealEstateAgent brokerage branch alongside the Organization node', () => {
    assert.equal(broker['@type'], 'RealEstateAgent');
    assert.equal(broker['@id'], 'https://taisartownhub.com/#realestateagent');
    assert.equal(broker['name'], BUSINESS.name);
  });

  it('emits a WebSite node whose publisher points at the Organization', () => {
    assert.equal(website['@type'], 'WebSite');
    assert.equal((website['publisher'] as JsonLd)?.['@id'], 'https://taisartownhub.com/#organization');
  });

  it('renders Organization, RealEstateAgent, WebSite, WebPage and BreadcrumbList JSON-LD plus meta/canonical head tags', () => {
    const html = renderSeoHead(SEO_ROUTES[0]);
    const markers = [
      'application/ld+json',
      '"@type":"Organization"',
      '"@type":"RealEstateAgent"',
      '"@type":"WebSite"',
      '"@type":"WebPage"',
      '"@type":"BreadcrumbList"',
    ];
    for (const marker of markers) {
      assert.ok(html.includes(marker), `renderSeoHead output missing marker: ${marker}`);
    }
    const description = html.match(/<meta name="description" content="([^"]+)"/)?.[1];
    assert.ok(description && description.length > 10, 'renderSeoHead output missing meta description');
    assert.ok(html.includes('rel="canonical"'), 'renderSeoHead output missing canonical link');
  });

  it('builds canonical absolute URLs on the production origin', () => {
    assert.equal(canonicalUrl(SEO_ROUTES[0]), 'https://taisartownhub.com/');
  });
});

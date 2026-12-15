<?php
// file: inc/listing/Filters/BeneficiariesFilter.php
declare(strict_types=1);

namespace Listing\Filters;

use Listing\Enums\Taxonomy;

final class BeneficiariesFilter extends AbstractTaxonomyFilter
{
    #[\Override]
    protected function getTaxonomy(): Taxonomy
    {
        return Taxonomy::BENEFICIARIES;
    }

    #[\Override]
    public function getId(): string
    {
        return 'beneficiaries';
    }

    #[\Override]
    public function getLabel(): string
    {
        return __('Beneficiaries', 'starwishx');
    }
}

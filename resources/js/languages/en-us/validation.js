export default {
    // common
    'common.selfNotAllowed': 'Cannot be itself',
    'common.max': 'Too long',
    'common.invalid': 'Invalid format',
    'common.notExists': 'Not found',

    // reference
    'reference.min': 'Required',
    'reference.not_in': 'Required',
    'reference.required': 'Required',
    'reference.required_if': 'Required',
    'reference.integer': '須為數字',
    'reference.properties.volume.regex': 'Only allow numbers and letters',
    'reference.properties.chapter.regex': 'Only allow number and letters',
    'reference.properties.pages_range.regex': 'Only allow number, letters, – and ,',
    'reference.regex': 'Format does not match',
    'reference.image': 'Format does not match (jpg, jpeg, png)',
    'reference.authors.exists': 'Author not found',
    'reference.properties.url': 'URL format does not match',

    // taxonName
    'taxonName.min': 'Required',
    'taxonName.integer': 'Must be a number',
    'taxonName.show_page.regex': 'Only allow number and letters',
    'taxonName.not_in': 'Required',
    'taxonName.required': 'Required',
    'taxonName.required_if': 'Required',
    'taxonName.required_without': 'Required',
    'taxonName.wrongCvTaxon': 'Must be an ICN name between genus and infraspecific rank',

    // person
    'person.required': 'Required',
    'person.min': 'At least after 1100',
    'person.digits': 'Only can be AD',
    'person.integer': 'Only can be a number',

    resourceNotFound: 'Resource not found',
    inputsInvalid: 'Input not valid',

    // usage
    // 'usage.wrongRank': 'Please select the correct rank',
    'usage.wrongParent': 'Please select the correct parent',
    'usage.parentSelf': 'Parent cannot be itself',
    'usage.parentRankNotHigher': 'Parent rank must be higher than this taxon',
    'usage.speciesParentRank': 'Parent of a species must be a genus, subgenus, section or subsection',
    'usage.infraspeciesParent': 'Parent of an infraspecific taxon must be its species',
    'usage.infraspeciesParentLayer': 'Parent must be the infraspecific taxon one level up',
    'usage.cultivarParent': 'Parent of a cultivar group / cultivar must be its prefix taxon (a cultivar may also use a cultivar group with the same prefix)',
    'usage.firstMustBeAccepted': 'First card should be accepted.',
    'usage.hasTaxonUsageExists': 'This usage has been referenced. Please use "Edit" instead of "Delete and Re-add".',
    'usage.hasReferenceUsageExists': 'Some usages could not be imported because identical records already exist. To update existing usages, please use "Edit Checklist" to make changes.',
    'usage.min': 'Required',
    'usage.not_in': 'Required',
    'usage.required': 'Required',
    'usage.required_if': 'Required',
    'usage.required_without': 'Required',
    'usage.integer': 'Must be a number',
    'usage.show_page.regex': 'Only allow number and letters',

    // user
    'user.required': 'Required',
    'user.email': 'Format does not match',

    'referenceUsagePrefix': "Reference that already has usages existing in the database cannot be imported. To make edits, please go to the reference page and edit checklist: ",
    'referenceHasFile': 'This reference has already been created and a PDF file is available. It cannot be imported. please go to the reference page and edit checklist:'

};

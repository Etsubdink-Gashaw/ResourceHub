import React from "react";
import BooksYearLayout from "./BooksYearLayout";

// Course lists are served by the backend Academic Catalog; this file
// only supplies the year and routes.
const BooksSecondYear = () => (
  <BooksYearLayout
    yearLabel="Second Year"
    year={2}
    currentPath="/BooksSecondYear"
    handoutsPath="/HandoutsSecondYear"
  />
);

export default BooksSecondYear;
